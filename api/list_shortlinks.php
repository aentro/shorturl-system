<?php
require_once '../database.php';

// 接收数据
$uid = $_POST['uid'] ?? '';
$accessToken = $_POST['access_token'] ?? '';

// 验证数据
if (empty($uid) || empty($accessToken)) {
    die(json_encode(['status' => 'error', 'message' => '缺少必要参数']));
}

// 验证访问令牌
$stmt = $pdo->prepare("
    SELECT u.id, u.is_banned 
    FROM access_tokens t 
    JOIN users u ON t.user_id = u.id 
    WHERE u.uid = :uid AND t.token_hash = :token_hash AND t.expires_at > NOW()
");
$stmt->execute([':uid' => $uid, ':token_hash' => md5($accessToken)]);
$token = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$token || $token['is_banned']) {
    die(json_encode(['status' => 'error', 'message' => '无效或已过期的访问令牌']));
}

// 获取短链接列表
$stmt = $pdo->prepare("
    SELECT short_code, long_url, expires_at, created_at, updated_at, clicks 
    FROM shortlinks 
    WHERE user_id = :user_id 
    ORDER BY created_at DESC
");
$stmt->execute([':user_id' => $token['id']]);
$links = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 格式化日期
foreach ($links as &$link) {
    $link['short_url'] = "https://www.baidu.com/{$uid}/{$link['short_code']}";
}

die(json_encode(['status' => 'success', 'links' => $links]));
?>
    