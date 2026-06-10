<?php
require_once '../database.php';

// 接收数据
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

// 验证数据
if (empty($username) || empty($password)) {
    die(json_encode(['status' => 'error', 'message' => '缺少必要参数']));
}

// 获取用户
$stmt = $pdo->prepare("SELECT uid, password_hash FROM users WHERE username = :username");
$stmt->execute([':username' => $username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user ||!password_verify($password, $user['password_hash'])) {
    die(json_encode(['status' => 'error', 'message' => '无效的用户名或密码,访问获取']));
}

die(json_encode(['status' => 'success', 'uid' => $user['uid']]));
?>