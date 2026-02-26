<?php
/**
 * 员工登录认证 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$input = getJsonInput();

$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        employeeLogin($db, $input);
        break;
        
    case 'verify':
        verifyToken($input);
        break;
        
    case 'me':
        getEmployeeInfo($db);
        break;
        
    default:
        if ($method === 'GET' && isset($_GET['code'])) {
            employeeLogin($db, ['login_code' => $_GET['code']]);
        } else {
            errorResponse('未知操作');
        }
}

/**
 * 员工登录
 */
function employeeLogin($db, $input) {
    if (empty($input['login_code'])) {
        errorResponse('请输入登录码');
    }
    
    $stmt = $db->prepare("SELECT id, name, phone, daily_wage, project_id FROM employees WHERE login_code = ? AND status = 'active'");
    $stmt->bindValue(1, strtoupper($input['login_code']));
    $result = $stmt->execute();
    $employee = $result->fetchArray(SQLITE3_ASSOC);
    
    if (!$employee) {
        errorResponse('登录码无效或员工已离职', 401);
    }
    
    // 生成 Token
    $token = jwtEncode([
        'employee_id' => $employee['id'],
        'name' => $employee['name'],
        'exp' => time() + 86400 * 30 // 30天有效
    ]);
    
    successResponse([
        'token' => $token,
        'employee' => $employee
    ], '登录成功');
}

/**
 * 验证 Token
 */
function verifyToken($input) {
    if (empty($input['token'])) {
        errorResponse('请提供 Token');
    }
    
    $payload = jwtDecode($input['token']);
    
    if (!$payload) {
        errorResponse('Token 无效或已过期', 401);
    }
    
    successResponse(['valid' => true, 'payload' => $payload]);
}

/**
 * 获取当前员工信息
 */
function getEmployeeInfo($db) {
    $payload = verifyEmployeeLogin();
    
    $stmt = $db->prepare("SELECT e.*, p.name as project_name FROM employees e LEFT JOIN projects p ON e.project_id = p.id WHERE e.id = ?");
    $stmt->bindValue(1, $payload['employee_id']);
    $result = $stmt->execute();
    $employee = $result->fetchArray(SQLITE3_ASSOC);
    
    if (!$employee) {
        errorResponse('员工不存在', 404);
    }
    
    // 移除敏感信息
    unset($employee['login_code']);
    
    successResponse($employee);
}
?>
