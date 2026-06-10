<?php
require_once '../database.php';

// 接收数据
$accessToken = $_POST['access_token'] ?? '';

// 验证数据
if (empty($accessToken)) {
    die(json_encode(['status' => 'error', 'message' => '缺少必要参数']));
}

// 验证访问令牌
$stmt = $pdo->prepare("
    SELECT u.id, u.is_admin 
    FROM access_tokens t 
    JOIN users u ON t.user_id = u.id 
    WHERE t.token_hash = :token_hash AND t.expires_at > NOW()
");
$stmt->execute([':token_hash' => md5($accessToken)]);
$token = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$token || !$token['is_admin']) {
    die(json_encode(['status' => 'error', 'message' => '无效或已过期的访问令牌']));
}

// 获取用户列表
$stmt = $pdo->prepare("SELECT username, uid, password_hash FROM users");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

die(json_encode(['status' => 'success', 'users' => $users]));
?>
    