<?php
/**
 * 项目管理 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$input = getJsonInput();

switch ($method) {
    case 'GET':
        if (isset($_GET['id'])) {
            getProject($db, (int)$_GET['id']);
        } else {
            getProjects($db);
        }
        break;
        
    case 'POST':
        createProject($db, $input);
        break;
        
    case 'PUT':
        updateProject($db, $input);
        break;
        
    case 'DELETE':
        deleteProject($db, $input);
        break;
        
    default:
        errorResponse('不支持的请求方法', 405);
}

/**
 * 获取项目列表
 */
function getProjects($db) {
    $status = $_GET['status'] ?? 'active';
    
    $sql = "SELECT p.*, 
            (SELECT COUNT(*) FROM employees e WHERE e.project_id = p.id AND e.status = 'active') as employee_count
            FROM projects p WHERE 1=1";
    
    if ($status !== 'all') {
        $sql .= " AND p.status = '$status'";
    }
    
    $sql .= " ORDER BY p.created_at DESC";
    
    $result = $db->query($sql);
    $projects = [];
    
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $projects[] = $row;
    }
    
    successResponse($projects);
}

/**
 * 获取单个项目
 */
function getProject($db, $id) {
    $stmt = $db->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->bindValue(1, $id);
    $result = $stmt->execute();
    $project = $result->fetchArray(SQLITE3_ASSOC);
    
    if (!$project) {
        errorResponse('项目不存在', 404);
    }
    
    successResponse($project);
}

/**
 * 创建项目
 */
function createProject($db, $input) {
    if (empty($input['name'])) {
        errorResponse('项目名称不能为空');
    }
    
    $stmt = $db->prepare("INSERT INTO projects (name, location, description, status) VALUES (?, ?, ?, ?)");
    $stmt->bindValue(1, $input['name']);
    $stmt->bindValue(2, $input['location'] ?? null);
    $stmt->bindValue(3, $input['description'] ?? null);
    $stmt->bindValue(4, $input['status'] ?? 'active');
    
    $result = $stmt->execute();
    
    if (!$result) {
        errorResponse('创建项目失败');
    }
    
    successResponse(['id' => $db->lastInsertRowID()], '项目创建成功');
}

/**
 * 更新项目
 */
function updateProject($db, $input) {
    if (empty($input['id'])) {
        errorResponse('缺少项目ID');
    }
    
    $fields = ['name', 'location', 'description', 'status'];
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
    
    $values[] = $input['id'];
    
    $sql = "UPDATE projects SET " . implode(', ', $updates) . " WHERE id = ?";
    $stmt = $db->prepare($sql);
    
    foreach ($values as $i => $value) {
        $stmt->bindValue($i + 1, $value);
    }
    
    $result = $stmt->execute();
    
    if (!$result) {
        errorResponse('更新项目失败');
    }
    
    successResponse(null, '项目信息已更新');
}

/**
 * 删除项目
 */
function deleteProject($db, $input) {
    if (empty($input['id'])) {
        errorResponse('缺少项目ID');
    }
    
    $id = $input['id'];
    
    // 检查是否有员工关联
    $count = $db->querySingle("SELECT COUNT(*) FROM employees WHERE project_id = $id AND status = 'active'");
    if ($count > 0) {
        errorResponse("该项目下还有 $count 名员工，无法删除");
    }
    
    $db->exec("DELETE FROM projects WHERE id = $id");
    successResponse(null, '项目已删除');
}
?>
