<?php
/**
 * 开支管理 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$input = getJsonInput();

switch ($method) {
    case 'GET':
        getPayments($db);
        break;
        
    case 'POST':
        if (isset($input['action'])) {
            switch ($input['action']) {
                case 'batch_add':
                    batchAddPayments($db, $input);
                    break;
                case 'batch_delete':
                    batchDeletePayments($db, $input);
                    break;
                default:
                    addPayment($db, $input);
            }
        } else {
            addPayment($db, $input);
        }
        break;
        
    case 'DELETE':
        deletePayment($db, $input);
        break;
        
    default:
        errorResponse('不支持的请求方法', 405);
}

/**
 * 获取开支列表
 */
function getPayments($db) {
    $month = $_GET['month'] ?? date('Y-m');
    $employeeId = $_GET['employee_id'] ?? null;
    $paymentType = $_GET['payment_type'] ?? null;
    
    $sql = "SELECT p.*, e.name as employee_name
            FROM payments p
            JOIN employees e ON p.employee_id = e.id
            WHERE p.date LIKE ?";
    $params = ["$month%"];
    
    if ($employeeId) {
        $sql .= " AND p.employee_id = ?";
        $params[] = $employeeId;
    }
    
    if ($paymentType) {
        $sql .= " AND p.payment_type = ?";
        $params[] = $paymentType;
    }
    
    $sql .= " ORDER BY p.date DESC, e.name";
    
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
 * 添加开支记录
 */
function addPayment($db, $input) {
    $required = ['employee_id', 'amount', 'date'];
    foreach ($required as $field) {
        if (!isset($input[$field])) {
            errorResponse("缺少必填字段: $field");
        }
    }
    
    $stmt = $db->prepare("INSERT INTO payments (employee_id, amount, payment_type, date, remark) VALUES (?, ?, ?, ?, ?)");
    $stmt->bindValue(1, $input['employee_id']);
    $stmt->bindValue(2, $input['amount']);
    $stmt->bindValue(3, $input['payment_type'] ?? 'cash');
    $stmt->bindValue(4, $input['date']);
    $stmt->bindValue(5, $input['remark'] ?? null);
    
    $result = $stmt->execute();
    
    if (!$result) {
        errorResponse('添加开支失败');
    }
    
    successResponse(['id' => $db->lastInsertRowID()], '开支记录添加成功');
}

/**
 * 批量添加开支
 */
function batchAddPayments($db, $input) {
    if (empty($input['payments']) || !is_array($input['payments'])) {
        errorResponse('请提供开支数据');
    }
    
    $successCount = 0;
    
    foreach ($input['payments'] as $payment) {
        if (empty($payment['employee_id']) || !isset($payment['amount'])) {
            continue;
        }
        
        $date = $payment['date'] ?? date('Y-m-d');
        $type = $payment['payment_type'] ?? 'cash';
        $remark = $payment['remark'] ?? '';
        $amount = $payment['amount'];
        $empId = $payment['employee_id'];
        
        $db->exec("INSERT INTO payments (employee_id, amount, payment_type, date, remark) VALUES ($empId, $amount, '$type', '$date', '$remark')");
        $successCount++;
    }
    
    successResponse(['success_count' => $successCount], "成功添加 $successCount 条开支记录");
}

/**
 * 批量删除开支
 */
function batchDeletePayments($db, $input) {
    if (empty($input['ids']) && empty($input['employee_ids'])) {
        errorResponse('请选择要删除的记录');
    }
    
    $count = 0;
    
    if (!empty($input['ids'])) {
        $ids = implode(',', $input['ids']);
        $count = $db->querySingle("SELECT COUNT(*) FROM payments WHERE id IN ($ids)");
        $db->exec("DELETE FROM payments WHERE id IN ($ids)");
    } elseif (!empty($input['employee_ids'])) {
        $employeeIds = implode(',', $input['employee_ids']);
        $where = "employee_id IN ($employeeIds)";
        
        if (!empty($input['month'])) {
            $where .= " AND date LIKE '" . $input['month'] . "%'";
        }
        
        $count = $db->querySingle("SELECT COUNT(*) FROM payments WHERE $where");
        $db->exec("DELETE FROM payments WHERE $where");
    }
    
    successResponse(['deleted_count' => $count], "已删除 $count 条开支记录");
}

/**
 * 删除单条开支
 */
function deletePayment($db, $input) {
    if (empty($input['id'])) {
        errorResponse('缺少开支ID');
    }
    
    $db->exec("DELETE FROM payments WHERE id = " . (int)$input['id']);
    successResponse(null, '开支记录已删除');
}
?>
