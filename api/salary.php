<?php
/**
 * 工资统计 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$input = getJsonInput();

if ($method !== 'GET') {
    errorResponse('仅支持 GET 请求', 405);
}

// 获取查询参数
$month = $_GET['month'] ?? date('Y-m');
$employeeId = $_GET['employee_id'] ?? null;
$projectId = $_GET['project_id'] ?? null;

// 获取员工列表及其工资统计
$sql = "SELECT 
    e.id,
    e.name,
    e.daily_wage,
    e.bank_account,
    e.bank_name,
    p.name as project_name,
    COALESCE(a.total_score, 0) as total_score,
    COALESCE(a.total_hours, 0) as total_hours,
    COALESCE(a.total_overtime, 0) as total_overtime,
    COALESCE(pay.cash_amount, 0) as cash_amount,
    COALESCE(pay.bank_amount, 0) as bank_amount,
    COALESCE(pay.other_amount, 0) as other_amount,
    COALESCE(pay.total_paid, 0) as total_paid
FROM employees e
LEFT JOIN projects p ON e.project_id = p.id
LEFT JOIN (
    SELECT 
        employee_id,
        SUM(score) as total_score,
        SUM(work_hours) as total_hours,
        SUM(overtime_hours) as total_overtime
    FROM attendance
    WHERE date LIKE ?
    GROUP BY employee_id
) a ON e.id = a.employee_id
LEFT JOIN (
    SELECT 
        employee_id,
        SUM(CASE WHEN payment_type = 'cash' THEN amount ELSE 0 END) as cash_amount,
        SUM(CASE WHEN payment_type = 'bank' THEN amount ELSE 0 END) as bank_amount,
        SUM(CASE WHEN payment_type NOT IN ('cash', 'bank') THEN amount ELSE 0 END) as other_amount,
        SUM(amount) as total_paid
    FROM payments
    WHERE date LIKE ?
    GROUP BY employee_id
) pay ON e.id = pay.employee_id
WHERE e.status = 'active'";

$params = ["$month%", "$month%"];

if ($employeeId) {
    $sql .= " AND e.id = ?";
    $params[] = $employeeId;
}

if ($projectId) {
    $sql .= " AND e.project_id = ?";
    $params[] = $projectId;
}

$sql .= " ORDER BY e.name";

$stmt = $db->prepare($sql);
foreach ($params as $i => $param) {
    $stmt->bindValue($i + 1, $param);
}

$result = $stmt->execute();
$salaryList = [];

while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    // 计算工天数（10分=1工天）
    $row['work_days'] = round($row['total_score'] / 10, 1);
    
    // 计算总工资
    $row['total_salary'] = round($row['work_days'] * $row['daily_wage'], 2);
    
    // 计算剩余工资
    $row['remaining_salary'] = round($row['total_salary'] - $row['total_paid'], 2);
    
    $salaryList[] = $row;
}

// 汇总统计
$summary = [
    'total_employees' => count($salaryList),
    'total_work_days' => array_sum(array_column($salaryList, 'work_days')),
    'total_salary' => array_sum(array_column($salaryList, 'total_salary')),
    'total_paid' => array_sum(array_column($salaryList, 'total_paid')),
    'total_remaining' => array_sum(array_column($salaryList, 'remaining_salary')),
    'total_cash' => array_sum(array_column($salaryList, 'cash_amount')),
    'total_bank' => array_sum(array_column($salaryList, 'bank_amount')),
];

successResponse([
    'list' => $salaryList,
    'summary' => $summary,
    'month' => $month
]);
?>
