<?php
require_once '../database.php';

// 接收数据
$accessToken = $_POST['access_token'] ?? '';
$userUid = $_POST['user_uid'] ?? '';
$action = $_POST['action'] ?? '';

// 验证数据
if (empty($accessToken) || empty($userUid) || empty($action)) {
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

// 获取目标用户
$stmt = $pdo->prepare("SELECT id, is_admin FROM users WHERE uid = :uid");
$stmt->execute([':uid' => $userUid]);
$targetUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$targetUser) {
    die(json_encode(['status' => 'error', 'message' => '用户不存在']));
}

// 不能操作管理员账户
if ($targetUser['is_admin']) {
    die(json_encode(['status' => 'error', 'message' => '不能对管理员账户执行此操作']));
}

// 执行操作
try {
    $pdo->beginTransaction();
    
    if ($action === 'ban') {
        $stmt = $pdo->prepare("UPDATE users SET is_banned = 1 WHERE id = :id");
        $stmt->execute([':id' => $targetUser['id']]);
    } elseif ($action === 'delete') {
        // 删除用户的短链接
        $stmt = $pdo->prepare("DELETE FROM shortlinks WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $targetUser['id']]);
        
        // 删除用户的访问令牌
        $stmt = $pdo->prepare("DELETE FROM access_tokens WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $targetUser['id']]);
        
        // 删除用户
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
        $stmt->execute([':id' => $targetUser['id']]);
    } else {
        throw new Exception('无效的操作类型');
    }
    
    $pdo->commit();
    die(json_encode(['status' => 'success', 'message' => "用户已{$action}"]));
} catch (Exception $e) {
    $pdo->rollBack();
    die(json_encode(['status' => 'error', 'message' => $e->getMessage()]));
}
?>
    