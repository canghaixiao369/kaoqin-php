<?php
/**
 * 数据库配置文件
 * 员工考勤与工资管理系统 - PHP版
 */

// 设置时区
date_default_timezone_set('Asia/Shanghai');

// 错误报告（生产环境关闭）
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS 头
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

// 处理 OPTIONS 预检请求
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// 数据库路径
define('DB_PATH', dirname(__DIR__) . '/data/attendance.db');

// JWT 密钥（用于员工登录）
define('JWT_SECRET', 'kaoqin_secret_key_2024_' . date('Ymd'));

/**
 * 获取数据库连接
 */
function getDB() {
    static $db = null;
    if ($db === null) {
        if (!file_exists(DB_PATH)) {
            // 创建数据库并初始化表
            $db = new SQLite3(DB_PATH);
            initDatabase($db);
        } else {
            $db = new SQLite3(DB_PATH);
        }
        $db->exec('PRAGMA journal_mode = WAL;');
        $db->exec('PRAGMA foreign_keys = ON;');
    }
    return $db;
}

/**
 * 初始化数据库表
 */
function initDatabase($db) {
    // 员工表
    $db->exec('CREATE TABLE IF NOT EXISTS employees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        id_card TEXT,
        phone TEXT,
        daily_wage REAL DEFAULT 0,
        bank_account TEXT,
        bank_name TEXT,
        address TEXT,
        emergency_contact TEXT,
        emergency_phone TEXT,
        hire_date TEXT,
        status TEXT DEFAULT "active",
        login_code TEXT UNIQUE,
        project_id INTEGER,
        remark TEXT,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )');

    // 项目表
    $db->exec('CREATE TABLE IF NOT EXISTS projects (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        location TEXT,
        description TEXT,
        status TEXT DEFAULT "active",
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )');

    // 考勤表
    $db->exec('CREATE TABLE IF NOT EXISTS attendance (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        employee_id INTEGER NOT NULL,
        date TEXT NOT NULL,
        score REAL DEFAULT 0,
        work_hours REAL DEFAULT 0,
        overtime_hours REAL DEFAULT 0,
        remark TEXT,
        project_id INTEGER,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (employee_id) REFERENCES employees(id),
        UNIQUE(employee_id, date)
    )');

    // 开支表
    $db->exec('CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        employee_id INTEGER NOT NULL,
        amount REAL NOT NULL,
        payment_type TEXT DEFAULT "cash",
        date TEXT NOT NULL,
        remark TEXT,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (employee_id) REFERENCES employees(id)
    )');

    // 系统设置表
    $db->exec('CREATE TABLE IF NOT EXISTS settings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        key TEXT UNIQUE NOT NULL,
        value TEXT,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )');

    // 创建索引
    $db->exec('CREATE INDEX IF NOT EXISTS idx_attendance_employee ON attendance(employee_id)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_attendance_date ON attendance(date)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_payments_employee ON payments(employee_id)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_payments_date ON payments(date)');
}

/**
 * JSON 响应
 */
function jsonResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit();
}

/**
 * 错误响应
 */
function errorResponse($message, $code = 400) {
    jsonResponse(['error' => $message], $code);
}

/**
 * 成功响应
 */
function successResponse($data = null, $message = '操作成功') {
    jsonResponse(['success' => true, 'message' => $message, 'data' => $data]);
}

/**
 * 获取请求体 JSON
 */
function getJsonInput() {
    $input = file_get_contents('php://input');
    return json_decode($input, true) ?? [];
}

/**
 * 生成登录码
 */
function generateLoginCode($length = 6) {
    return strtoupper(bin2hex(random_bytes($length / 2)));
}

/**
 * 简单 JWT 编码
 */
function jwtEncode($payload) {
    $header = base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $payload = base64_encode(json_encode($payload));
    $signature = base64_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    return "$header.$payload.$signature";
}

/**
 * 简单 JWT 解码
 */
function jwtDecode($token) {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    
    $signature = base64_encode(hash_hmac('sha256', "$parts[0].$parts[1]", JWT_SECRET, true));
    if ($signature !== $parts[2]) return null;
    
    return json_decode(base64_decode($parts[1]), true);
}

/**
 * 验证员工登录
 */
function verifyEmployeeLogin() {
    $headers = getallheaders();
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    
    if (!preg_match('/Bearer\s+(.+)$/i', $auth, $matches)) {
        errorResponse('未授权访问', 401);
    }
    
    $payload = jwtDecode($matches[1]);
    if (!$payload || !isset($payload['employee_id'])) {
        errorResponse('登录已过期，请重新登录', 401);
    }
    
    return $payload;
}

/**
 * 解析身份证信息
 */
function parseIdCard($idCard) {
    if (strlen($idCard) !== 18) return null;
    
    $result = [];
    
    // 出生日期
    $result['birthday'] = substr($idCard, 6, 8);
    $result['birthday_formatted'] = substr($idCard, 6, 4) . '-' . substr($idCard, 10, 2) . '-' . substr($idCard, 12, 2);
    
    // 性别
    $result['gender'] = (int)substr($idCard, 16, 1) % 2 === 1 ? '男' : '女';
    
    // 年龄
    $birthYear = (int)substr($idCard, 6, 4);
    $result['age'] = date('Y') - $birthYear;
    
    // 属相
    $animals = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
    $result['zodiac'] = $animals[($birthYear - 1900) % 12];
    
    // 星座
    $month = (int)substr($idCard, 10, 2);
    $day = (int)substr($idCard, 12, 2);
    $result['constellation'] = getConstellation($month, $day);
    
    return $result;
}

/**
 * 获取星座
 */
function getConstellation($month, $day) {
    $constellations = [
        ['水瓶座', 1, 20], ['双鱼座', 2, 19], ['白羊座', 3, 21],
        ['金牛座', 4, 20], ['双子座', 5, 21], ['巨蟹座', 6, 22],
        ['狮子座', 7, 23], ['处女座', 8, 23], ['天秤座', 9, 23],
        ['天蝎座', 10, 23], ['射手座', 11, 22], ['摩羯座', 12, 22]
    ];
    
    $index = $month - 1;
    if ($day < $constellations[$index][2]) {
        $index = ($index + 11) % 12;
    }
    return $constellations[$index][0];
}

// 初始化数据库连接
getDB();
?>
