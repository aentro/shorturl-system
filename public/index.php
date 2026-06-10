<?php
require_once '../database.php';

// 获取URL中的参数
$path = $_SERVER['REQUEST_URI'];
$parts = explode('/', trim($path, '/'));

// 验证URL格式
if (count($parts) !== 2) {
    http_response_code(404);
    die('无效的短链接');
}

list($uid, $shortCode) = $parts;

// 获取用户ID
$stmt = $pdo->prepare("SELECT id FROM users WHERE uid = :uid AND is_banned = 0");
$stmt->execute([':uid' => $uid]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(404);
    die('用户不存在或已被封禁');
}

// 获取短链接信息
$stmt = $pdo->prepare("
    SELECT long_url 
    FROM shortlinks 
    WHERE user_id = :user_id AND short_code = :short_code 
    AND (expires_at IS NULL OR expires_at > NOW())
");
$stmt->execute([':user_id' => $user['id'], ':short_code' => $shortCode]);
$link = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$link) {
    http_response_code(404);
    die('短链接不存在或已过期');
}

// 更新点击计数
$stmt = $pdo->prepare("UPDATE shortlinks SET clicks = clicks + 1 WHERE user_id = :user_id AND short_code = :short_code");
$stmt->execute([':user_id' => $user['id'], ':short_code' => $shortCode]);

// 重定向到长URL
header("Location: " . $link['long_url']);
exit;
?>
    