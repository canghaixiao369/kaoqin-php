<?php
/**
 * 员工管理 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$input = getJsonInput();

switch ($method) {
    case 'GET':
        // 获取员工列表或单个员工
        if (isset($_GET['id'])) {
            getEmployee($db, (int)$_GET['id']);
        } else {
            getEmployees($db);
        }
        break;
        
    case 'POST':
        // 创建员工
        createEmployee($db, $input);
        break;
        
    case 'PUT':
        // 更新员工
        updateEmployee($db, $input);
        break;
        
    case 'DELETE':
        // 删除员工
        deleteEmployee($db, $input);
        break;
        
    default:
        errorResponse('不支持的请求方法', 405);
}

/**
 * 获取员工列表
 */
function getEmployees($db) {
    $status = $_GET['status'] ?? 'active';
    $projectId = $_GET['project_id'] ?? null;
    $search = $_GET['search'] ?? '';
    
    $sql = "SELECT e.*, p.name as project_name 
            FROM employees e 
            LEFT JOIN projects p ON e.project_id = p.id 
            WHERE 1=1";
    $params = [];
    
    if ($status !== 'all') {
        $sql .= " AND e.status = ?";
        $params[] = $status;
    }
    
    if ($projectId) {
        $sql .= " AND e.project_id = ?";
        $params[] = $projectId;
    }
    
    if ($search) {
        $sql .= " AND (e.name LIKE ? OR e.phone LIKE ? OR e.id_card LIKE ?)";
        $searchTerm = "%$search%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    $sql .= " ORDER BY e.created_at DESC";
    
    $stmt = $db->prepare($sql);
    foreach ($params as $i => $param) {
        $stmt->bindValue($i + 1, $param);
    }
    
    $result = $stmt->execute();
    $employees = [];
    
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $employees[] = $row;
    }
    
    successResponse($employees);
}

/**
 * 获取单个员工
 */
function getEmployee($db, $id) {
    $stmt = $db->prepare("SELECT e.*, p.name as project_name 
                          FROM employees e 
                          LEFT JOIN projects p ON e.project_id = p.id 
                          WHERE e.id = ?");
    $stmt->bindValue(1, $id);
    $result = $stmt->execute();
    $employee = $result->fetchArray(SQLITE3_ASSOC);
    
    if (!$employee) {
        errorResponse('员工不存在', 404);
    }
    
    // 解析身份证信息
    if ($employee['id_card']) {
        $employee['id_card_info'] = parseIdCard($employee['id_card']);
    }
    
    successResponse($employee);
}

/**
 * 创建员工
 */
function createEmployee($db, $input) {
    $required = ['name'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            errorResponse("缺少必填字段: $field");
        }
    }
    
    // 生成登录码
    $loginCode = generateLoginCode();
    while (true) {
        $check = $db->querySingle("SELECT id FROM employees WHERE login_code = '$loginCode'");
        if (!$check) break;
        $loginCode = generateLoginCode();
    }
    
    $stmt = $db->prepare("INSERT INTO employees 
        (name, id_card, phone, daily_wage, bank_account, bank_name, 
         address, emergency_contact, emergency_phone, hire_date, 
         status, login_code, project_id, remark) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $stmt->bindValue(1, $input['name']);
    $stmt->bindValue(2, $input['id_card'] ?? null);
    $stmt->bindValue(3, $input['phone'] ?? null);
    $stmt->bindValue(4, $input['daily_wage'] ?? 0);
    $stmt->bindValue(5, $input['bank_account'] ?? null);
    $stmt->bindValue(6, $input['bank_name'] ?? null);
    $stmt->bindValue(7, $input['address'] ?? null);
    $stmt->bindValue(8, $input['emergency_contact'] ?? null);
    $stmt->bindValue(9, $input['emergency_phone'] ?? null);
    $stmt->bindValue(10, $input['hire_date'] ?? date('Y-m-d'));
    $stmt->bindValue(11, $input['status'] ?? 'active');
    $stmt->bindValue(12, $loginCode);
    $stmt->bindValue(13, $input['project_id'] ?? null);
    $stmt->bindValue(14, $input['remark'] ?? null);
    
    $result = $stmt->execute();
    
    if (!$result) {
        errorResponse('创建员工失败');
    }
    
    $id = $db->lastInsertRowID();
    
    successResponse([
        'id' => $id,
        'login_code' => $loginCode
    ], '员工创建成功');
}

/**
 * 更新员工
 */
function updateEmployee($db, $input) {
    if (empty($input['id'])) {
        errorResponse('缺少员工ID');
    }
    
    $fields = ['name', 'id_card', 'phone', 'daily_wage', 'bank_account', 
               'bank_name', 'address', 'emergency_contact', 'emergency_phone', 
               'hire_date', 'status', 'project_id', 'remark'];
    
    $updates = [];
    $values = [];
    
    foreach ($fields as $field) {
        if (isset($input[$field])) {
            $updates[] = "$field = ?";
            $values[] = $input[$field];
        }
    }
    
    if (empty($updates)) {
        errorResponse('没有要更新的字段');
    }
    
    $updates[] = "updated_at = datetime('now')";
    $values[] = $input['id'];
    
    $sql = "UPDATE employees SET " . implode(', ', $updates) . " WHERE id = ?";
    $stmt = $db->prepare($sql);
    
    foreach ($values as $i => $value) {
        $stmt->bindValue($i + 1, $value);
    }
    
    $result = $stmt->execute();
    
    if (!$result) {
        errorResponse('更新员工失败');
    }
    
    successResponse(null, '员工信息已更新');
}

/**
 * 删除员工
 */
function deleteEmployee($db, $input) {
    if (empty($input['id'])) {
        errorResponse('缺少员工ID');
    }
    
    $id = $input['id'];
    
    // 检查是否有考勤记录
    $count = $db->querySingle("SELECT COUNT(*) FROM attendance WHERE employee_id = $id");
    if ($count > 0) {
        // 软删除
        $db->exec("UPDATE employees SET status = 'deleted', updated_at = datetime('now') WHERE id = $id");
        successResponse(null, '员工已标记为删除');
    } else {
        // 硬删除
        $db->exec("DELETE FROM employees WHERE id = $id");
        successResponse(null, '员工已删除');
    }
}
?>
