<?php
require_once '../database.php';
require_once '../utils.php';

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

// 生成邀请码
do {
    $icid = generateRandomString(5);
    $stmt = $pdo->prepare("SELECT id FROM invite_codes WHERE code = :code");
    $stmt->execute([':code' => $icid]);
} while ($stmt->fetch());

// 保存邀请码
$stmt = $pdo->prepare("INSERT INTO invite_codes (code, created_by) VALUES (:code, :created_by)");
$stmt->execute([':code' => $icid, ':created_by' => $token['id']]);

die(json_encode(['status' => 'success', 'icid' => $icid]));
?>
    