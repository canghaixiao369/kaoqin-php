# 员工考勤与工资管理系统 (PHP版)

一个简洁高效的员工考勤与工资管理系统，使用 HTML + PHP + SQLite 开发，无需 Node.js 环境。

## 特性

- ✅ 纯 HTML + PHP 实现，部署简单
- ✅ SQLite 数据库，无需配置外部数据库
- ✅ 批量添加/删除考勤和开支
- ✅ 工资自动计算
- ✅ 数据导出 (CSV格式)
- ✅ 员工端独立访问
- ✅ 响应式设计，支持手机访问

## 环境要求

- PHP 7.4+ (推荐 PHP 8.x)
- SQLite3 扩展
- Web 服务器 (Apache/Nginx)

## 快速部署

### 方式一：直接部署

1. 将所有文件上传到 Web 服务器目录
2. 确保 `data/` 目录有写入权限：`chmod 777 data`
3. 访问 `http://你的域名/` 即可使用

### 方式二：Apache 配置

```apache
<VirtualHost *:80>
    ServerName kaoqin.example.com
    DocumentRoot /var/www/kaoqin-php
    
    <Directory /var/www/kaoqin-php>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### 方式三：Nginx 配置

```nginx
server {
    listen 80;
    server_name kaoqin.example.com;
    root /var/www/kaoqin-php;
    index index.html;
    
    location / {
        try_files $uri $uri/ =404;
    }
    
    location /api {
        try_files $uri =404;
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
    
    location ~* ^/(data)/ {
        deny all;
    }
}
```

## 访问地址

| 端点 | 地址 |
|-----|------|
| 管理端 | `http://你的域名/` |
| 员工端 | `http://你的域名/employee.html` |

## 功能说明

### 管理端功能

- **员工管理**：添加、编辑、删除员工，自动生成登录码
- **项目管理**：管理工程项目
- **考勤管理**：
  - 批量添加考勤（按月或按日期）
  - 批量删除考勤
  - 自动计算工分（10分=1工天）
- **开支管理**：
  - 批量添加开支（现金/银行/其他）
  - 批量删除开支
- **工资统计**：自动计算工天、总工资、已支付、待支付
- **数据导出**：导出 CSV 格式

### 员工端功能

- **登录**：使用6位登录码登录
- **查看考勤**：查看个人考勤记录
- **查看开支**：查看个人开支记录
- **查看工资**：查看工资统计

## 考勤计分规则

- 10分 = 1工天
- 工作满10小时 = 10分（1工天）
- 加班1小时 = 1分

## 工资计算公式

```
工天数 = 总工分 ÷ 10
总工资 = 工天数 × 日薪
剩余工资 = 总工资 - 已支付
```

## 数据存储

```
data/
└── attendance.db    # SQLite 数据库文件
```

**备份数据只需复制 `data/attendance.db` 文件！**

## 权限设置

```bash
# 设置数据目录权限
chmod 777 data/

# 设置文件所有者（根据实际情况）
chown -R www-data:www-data data/
```

## 常见问题

### 1. 页面无法访问

检查 Web 服务器配置和 PHP 是否正常工作。

### 2. 数据保存失败

确保 `data/` 目录有写入权限：
```bash
chmod 777 data/
```

### 3. 中文乱码

确保 PHP 文件编码为 UTF-8，数据库已设置 UTF-8。

## 技术栈

- 前端：HTML5 + CSS3 + JavaScript (原生)
- 后端：PHP 8.x
- 数据库：SQLite3
- UI：响应式设计

## 文件结构

```
kaoqin-php/
├── index.html          # 管理端页面
├── employee.html       # 员工端页面
├── css/
│   └── style.css       # 样式表
├── js/
│   └── app.js          # 管理端脚本
├── api/
│   ├── config.php      # 数据库配置
│   ├── employees.php   # 员工 API
│   ├── projects.php    # 项目 API
│   ├── attendance.php  # 考勤 API
│   ├── payments.php    # 开支 API
│   ├── salary.php      # 工资 API
│   ├── auth.php        # 认证 API
│   └── export.php      # 导出 API
├── data/
│   └── .htaccess       # 保护数据目录
└── README.md           # 说明文档
```

## License

MIT
