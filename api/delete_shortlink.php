<?php
require_once '../database.php';

// 接收数据
$uid = $_POST['uid'] ?? '';
$accessToken = $_POST['access_token'] ?? '';
$shortCode = $_POST['short_code'] ?? '';
$expiresAt = $_POST['expires_at'] ?? '';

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

try {
    $pdo->beginTransaction();
    
    if (!empty($shortCode)) {
        // 删除指定短码（有效期必须为空）
        if (!empty($expiresAt)) {
            throw new Exception('当指定短码时，有效期参数必须为空');
        }
        
        $stmt = $pdo->prepare("DELETE FROM shortlinks WHERE user_id = :user_id AND short_code = :short_code");
        $stmt->execute([':user_id' => $token['id'], ':short_code' => $shortCode]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception('短码不存在或已被删除');
        }
    } elseif (!empty($expiresAt)) {
        // 删除所有早于指定有效期的短码
        $stmt = $pdo->prepare("DELETE FROM shortlinks WHERE user_id = :user_id AND expires_at < :expires_at");
        $stmt->execute([':user_id' => $token['id'], ':expires_at' => $expiresAt]);
    } else {
        // 删除该用户的所有短码
        $stmt = $pdo->prepare("DELETE FROM shortlinks WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $token['id']]);
    }
    
    $pdo->commit();
    die(json_encode(['status' => 'success', 'message' => '删除成功']));
} catch (Exception $e) {
    $pdo->rollBack();
    die(json_encode(['status' => 'error', 'message' => $e->getMessage()]));
}
?>
    