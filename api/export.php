<?php
/**
 * 数据导出 API
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'GET') {
    errorResponse('仅支持 GET 请求', 405);
}

$type = $_GET['type'] ?? 'all';
$month = $_GET['month'] ?? date('Y-m');

// 设置 Excel 导出头
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="kaoqin_export_' . $month . '.xlsx"');
header('Cache-Control: max-age=0');

// 简单的 Excel 生成（CSV 格式，兼容性好）
if ($type === 'csv' || !class_exists('ZipArchive')) {
    exportCSV($db, $month);
} else {
    // 这里可以扩展为真正的 Excel 格式
    exportCSV($db, $month);
}

/**
 * 导出 CSV 格式
 */
function exportCSV($db, $month) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kaoqin_export_' . $month . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // BOM 头，解决 Excel 中文乱码
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    
    // 工资统计表
    fputcsv($output, ['=== 工资统计表 ===']);
    fputcsv($output, ['员工姓名', '所属项目', '日薪', '总工分', '工天数', '总工资', '现金支出', '银行打卡', '其他支出', '已支付', '剩余工资']);
    
    // 获取工资数据
    $sql = "SELECT 
        e.name,
        COALESCE(p.name, '') as project_name,
        e.daily_wage,
        COALESCE(a.total_score, 0) as total_score,
        COALESCE(pay.cash_amount, 0) as cash_amount,
        COALESCE(pay.bank_amount, 0) as bank_amount,
        COALESCE(pay.other_amount, 0) as other_amount,
        COALESCE(pay.total_paid, 0) as total_paid
    FROM employees e
    LEFT JOIN projects p ON e.project_id = p.id
    LEFT JOIN (
        SELECT employee_id, SUM(score) as total_score
        FROM attendance WHERE date LIKE ?
        GROUP BY employee_id
    ) a ON e.id = a.employee_id
    LEFT JOIN (
        SELECT 
            employee_id,
            SUM(CASE WHEN payment_type = 'cash' THEN amount ELSE 0 END) as cash_amount,
            SUM(CASE WHEN payment_type = 'bank' THEN amount ELSE 0 END) as bank_amount,
            SUM(CASE WHEN payment_type NOT IN ('cash', 'bank') THEN amount ELSE 0 END) as other_amount,
            SUM(amount) as total_paid
        FROM payments WHERE date LIKE ?
        GROUP BY employee_id
    ) pay ON e.id = pay.employee_id
    WHERE e.status = 'active'
    ORDER BY e.name";
    
    $stmt = $db->prepare($sql);
    $stmt->bindValue(1, "$month%");
    $stmt->bindValue(2, "$month%");
    $result = $stmt->execute();
    
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $workDays = round($row['total_score'] / 10, 1);
        $totalSalary = round($workDays * $row['daily_wage'], 2);
        $remaining = round($totalSalary - $row['total_paid'], 2);
        
        fputcsv($output, [
            $row['name'],
            $row['project_name'],
            $row['daily_wage'],
            $row['total_score'],
            $workDays,
            $totalSalary,
            $row['cash_amount'],
            $row['bank_amount'],
            $row['other_amount'],
            $row['total_paid'],
            $remaining
        ]);
    }
    
    // 空行
    fputcsv($output, []);
    
    // 考勤明细表
    fputcsv($output, ['=== 考勤明细表 ===']);
    fputcsv($output, ['日期', '员工姓名', '工分', '工作时长', '加班时长', '备注']);
    
    $stmt = $db->prepare("SELECT a.date, e.name, a.score, a.work_hours, a.overtime_hours, a.remark
                          FROM attendance a
                          JOIN employees e ON a.employee_id = e.id
                          WHERE a.date LIKE ?
                          ORDER BY a.date, e.name");
    $stmt->bindValue(1, "$month%");
    $result = $stmt->execute();
    
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        fputcsv($output, [
            $row['date'],
            $row['name'],
            $row['score'],
            $row['work_hours'],
            $row['overtime_hours'],
            $row['remark']
        ]);
    }
    
    // 空行
    fputcsv($output, []);
    
    // 开支明细表
    fputcsv($output, ['=== 开支明细表 ===']);
    fputcsv($output, ['日期', '员工姓名', '金额', '支付方式', '备注']);
    
    $stmt = $db->prepare("SELECT p.date, e.name, p.amount, p.payment_type, p.remark
                          FROM payments p
                          JOIN employees e ON p.employee_id = e.id
                          WHERE p.date LIKE ?
                          ORDER BY p.date, e.name");
    $stmt->bindValue(1, "$month%");
    $result = $stmt->execute();
    
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        fputcsv($output, [
            $row['date'],
            $row['name'],
            $row['amount'],
            $row['payment_type'],
            $row['remark']
        ]);
    }
    
    fclose($output);
    exit();
}
?>
