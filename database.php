<?php
// 数据库配置
$host = 'localhost';
$dbname = 'shorturl';
$username = 'shorturl';
$password = 'shorturl123';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 创建表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT PRIMARY KEY AUTO_INCREMENT,
            username VARCHAR(50) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            uid VARCHAR(6) UNIQUE NOT NULL,
            is_admin TINYINT(1) DEFAULT 0,
            is_banned TINYINT(1) DEFAULT 0,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS invite_codes (
            id INT PRIMARY KEY AUTO_INCREMENT,
            code VARCHAR(5) UNIQUE NOT NULL,
            created_by INT NOT NULL,
            used_by INT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            used_at DATETIME DEFAULT NULL,
            FOREIGN KEY (created_by) REFERENCES users(id),
            FOREIGN KEY (used_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS access_tokens (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            token_hash VARCHAR(255) UNIQUE NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS shortlinks (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            long_url TEXT NOT NULL,
            short_code VARCHAR(30) NOT NULL,
            expires_at DATETIME DEFAULT NULL,
            clicks INT DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY user_short_code (user_id, short_code),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    
    // 初始化管理员
    $stmt = $pdo->prepare("SELECT id FROM users WHERE is_admin = 1");
    $stmt->execute();
    if ($stmt->rowCount() === 0) {
        $adminPassword = '123456';
        $adminPasswordHash = password_hash($adminPassword, PASSWORD_DEFAULT);
        do {
            $adminUid = bin2hex(random_bytes(3));
            $stmt = $pdo->prepare("SELECT id FROM users WHERE uid = :uid");
            $stmt->execute([':uid' => $adminUid]);
        } while ($stmt->fetch());
        
        $pdo->exec("
            INSERT INTO users (username, password_hash, uid, is_admin, created_at)
            VALUES ('admin', '$adminPasswordHash', '$adminUid', 1, NOW())
        ");
    }
} catch(PDOException $e) {
    die("数据库连接失败: " . $e->getMessage());
}
