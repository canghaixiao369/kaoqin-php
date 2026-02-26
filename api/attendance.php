<?php
/**
 * 考勤管理 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$input = getJsonInput();

switch ($method) {
    case 'GET':
        if (isset($_GET['employee_id'])) {
            getAttendanceByEmployee($db);
        } else {
            getAttendanceList($db);
        }
        break;
        
    case 'POST':
        if (isset($input['action'])) {
            switch ($input['action']) {
                case 'batch_add':
                    batchAddAttendance($db, $input);
                    break;
                case 'batch_delete':
                    batchDeleteAttendance($db, $input);
                    break;
                default:
                    addAttendance($db, $input);
            }
        } else {
            addAttendance($db, $input);
        }
        break;
        
    case 'DELETE':
        deleteAttendance($db, $input);
        break;
        
    default:
        errorResponse('不支持的请求方法', 405);
}

/**
 * 获取考勤列表
 */
function getAttendanceList($db) {
    $month = $_GET['month'] ?? date('Y-m');
    $employeeId = $_GET['employee_id'] ?? null;
    $projectId = $_GET['project_id'] ?? null;
    
    $sql = "SELECT a.*, e.name as employee_name, e.daily_wage, p.name as project_name
            FROM attendance a
            JOIN employees e ON a.employee_id = e.id
            LEFT JOIN projects p ON a.project_id = p.id
            WHERE a.date LIKE ?";
    $params = ["$month%"];
    
    if ($employeeId) {
        $sql .= " AND a.employee_id = ?";
        $params[] = $employeeId;
    }
    
    if ($projectId) {
        $sql .= " AND a.project_id = ?";
        $params[] = $projectId;
    }
    
    $sql .= " ORDER BY a.date DESC, e.name";
    
    $stmt = $db->prepare($sql);
    foreach ($params as $i => $param) {
        $stmt->bindValue($i + 1, $param);
    }
    
    $result = $stmt->execute();
    $list = [];
    
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $list[] = $row;
    }
    
    successResponse($list);
}

/**
 * 获取员工考勤记录
 */
function getAttendanceByEmployee($db) {
    $employeeId = (int)$_GET['employee_id'];
    $month = $_GET['month'] ?? date('Y-m');
    
    // 考勤记录
    $stmt = $db->prepare("SELECT * FROM attendance WHERE employee_id = ? AND date LIKE ? ORDER BY date");
    $stmt->bindValue(1, $employeeId);
    $stmt->bindValue(2, "$month%");
    $result = $stmt->execute();
    
    $records = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $records[] = $row;
    }
    
    // 统计
    $stmt = $db->prepare("SELECT 
        COUNT(*) as total_days,
        SUM(score) as total_score,
        SUM(work_hours) as total_hours,
        SUM(overtime_hours) as total_overtime
        FROM attendance WHERE employee_id = ? AND date LIKE ?");
    $stmt->bindValue(1, $employeeId);
    $stmt->bindValue(2, "$month%");
    $stats = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    
    // 工天数
    $stats['work_days'] = round($stats['total_score'] / 10, 1);
    
    successResponse([
        'records' => $records,
        'stats' => $stats
    ]);
}

/**
 * 添加考勤记录
 */
function addAttendance($db, $input) {
    $required = ['employee_id', 'date'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            errorResponse("缺少必填字段: $field");
        }
    }
    
    // 检查是否已存在
    $stmt = $db->prepare("SELECT id FROM attendance WHERE employee_id = ? AND date = ?");
    $stmt->bindValue(1, $input['employee_id']);
    $stmt->bindValue(2, $input['date']);
    $existing = $stmt->execute()->fetchArray();
    
    $score = $input['score'] ?? 0;
    $workHours = $input['work_hours'] ?? 0;
    $overtimeHours = $input['overtime_hours'] ?? 0;
    
    // 自动计算分数：工作满10小时=10分（1工天），超过部分为加班分
    if ($workHours > 0 && $score == 0) {
        if ($workHours >= 10) {
            $score = 10 + ($workHours - 10); // 10分 + 加班分
        } else {
            $score = $workHours; // 不足10小时按小时计分
        }
    }
    
    if ($existing) {
        // 更新
        $stmt = $db->prepare("UPDATE attendance SET score = ?, work_hours = ?, overtime_hours = ?, remark = ?, project_id = ? WHERE id = ?");
        $stmt->bindValue(1, $score);
        $stmt->bindValue(2, $workHours);
        $stmt->bindValue(3, $overtimeHours);
        $stmt->bindValue(4, $input['remark'] ?? null);
        $stmt->bindValue(5, $input['project_id'] ?? null);
        $stmt->bindValue(6, $existing['id']);
        $stmt->execute();
        
        successResponse(['id' => $existing['id']], '考勤已更新');
    } else {
        // 新增
        $stmt = $db->prepare("INSERT INTO attendance (employee_id, date, score, work_hours, overtime_hours, remark, project_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bindValue(1, $input['employee_id']);
        $stmt->bindValue(2, $input['date']);
        $stmt->bindValue(3, $score);
        $stmt->bindValue(4, $workHours);
        $stmt->bindValue(5, $overtimeHours);
        $stmt->bindValue(6, $input['remark'] ?? null);
        $stmt->bindValue(7, $input['project_id'] ?? null);
        $stmt->execute();
        
        successResponse(['id' => $db->lastInsertRowID()], '考勤添加成功');
    }
}

/**
 * 批量添加考勤
 */
function batchAddAttendance($db, $input) {
    if (empty($input['employee_ids']) || !is_array($input['employee_ids'])) {
        errorResponse('请选择员工');
    }
    
    if (empty($input['dates']) && empty($input['month'])) {
        errorResponse('请选择日期');
    }
    
    $employeeIds = $input['employee_ids'];
    $score = $input['score'] ?? 10;
    $workHours = $input['work_hours'] ?? 10;
    $overtimeHours = $input['overtime_hours'] ?? 0;
    $remark = $input['remark'] ?? '';
    $projectId = $input['project_id'] ?? null;
    
    // 获取日期列表
    $dates = [];
    if (!empty($input['dates'])) {
        $dates = $input['dates'];
    } elseif (!empty($input['month'])) {
        // 生成整月的日期
        $month = $input['month'];
        $daysInMonth = date('t', strtotime("$month-01"));
        for ($i = 1; $i <= $daysInMonth; $i++) {
            $dates[] = $month . '-' . str_pad($i, 2, '0', STR_PAD_LEFT);
        }
    }
    
    $successCount = 0;
    $skipCount = 0;
    
    foreach ($employeeIds as $empId) {
        foreach ($dates as $date) {
            // 检查是否已存在
            $existing = $db->querySingle("SELECT id FROM attendance WHERE employee_id = $empId AND date = '$date'");
            
            if ($existing) {
                // 更新
                $db->exec("UPDATE attendance SET score = $score, work_hours = $workHours, overtime_hours = $overtimeHours, remark = '$remark', project_id = " . ($projectId ?: 'NULL') . " WHERE id = $existing");
                $successCount++;
            } else {
                // 新增
                $db->exec("INSERT INTO attendance (employee_id, date, score, work_hours, overtime_hours, remark, project_id) VALUES ($empId, '$date', $score, $workHours, $overtimeHours, '$remark', " . ($projectId ?: 'NULL') . ")");
                $successCount++;
            }
        }
    }
    
    successResponse([
        'success_count' => $successCount,
        'skip_count' => $skipCount
    ], "成功添加/更新 $successCount 条考勤记录");
}

/**
 * 批量删除考勤
 */
function batchDeleteAttendance($db, $input) {
    if (empty($input['employee_ids']) || !is_array($input['employee_ids'])) {
        errorResponse('请选择员工');
    }
    
    $employeeIds = implode(',', $input['employee_ids']);
    $where = "employee_id IN ($employeeIds)";
    
    if (!empty($input['month'])) {
        $where .= " AND date LIKE '" . $input['month'] . "%'";
    } elseif (!empty($input['dates'])) {
        $dates = array_map(function($d) { return "'$d'"; }, $input['dates']);
        $where .= " AND date IN (" . implode(',', $dates) . ")";
    }
    
    $count = $db->querySingle("SELECT COUNT(*) FROM attendance WHERE $where");
    $db->exec("DELETE FROM attendance WHERE $where");
    
    successResponse(['deleted_count' => $count], "已删除 $count 条考勤记录");
}

/**
 * 删除单条考勤
 */
function deleteAttendance($db, $input) {
    if (empty($input['id'])) {
        errorResponse('缺少考勤ID');
    }
    
    $db->exec("DELETE FROM attendance WHERE id = " . (int)$input['id']);
    successResponse(null, '考勤记录已删除');
}
?>
