<?php
require_once '../database.php';

// 接收数据
$uid = $_POST['uid'] ?? '';
$password = $_POST['password'] ?? '';

// 验证数据
if (empty($uid) || empty($password)) {
    die(json_encode(['status' => 'error', 'message' => '缺少必要参数']));
}

// 获取用户
$stmt = $pdo->prepare("SELECT id, username, password_hash FROM users WHERE uid = :uid");
$stmt->execute([':uid' => $uid]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || !password_verify($password, $user['password_hash'])) {
    die(json_encode(['status' => 'error', 'message' => '无效的UID或密码']));
}

try {
    $pdo->beginTransaction();

    // 获取用户现有的token数量
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM access_tokens WHERE user_id = :user_id");
    $stmt->execute([':user_id' => $user['id']]);
    $countResult = $stmt->fetch(PDO::FETCH_ASSOC);
    $tokenCount = (int)$countResult['count'];

    // 如果token数量超过3个，随机删除一个旧token
    if ($tokenCount >= 2) {
        $stmt = $pdo->prepare("
            DELETE FROM access_tokens 
            WHERE id = (
                SELECT id FROM (
                    SELECT id FROM access_tokens 
                    WHERE user_id = :user_id 
                    ORDER BY RAND() 
                    LIMIT 1
                ) AS t
            )
        ");
        $stmt->execute([':user_id' => $user['id']]);
    }

    // 生成访问令牌
    $accessToken = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));
    $createdAt = date('Y-m-d H:i:s');

    // 保存令牌到数据库
    $stmt = $pdo->prepare("
        INSERT INTO access_tokens (user_id, token_hash, expires_at, created_at) 
        VALUES (:user_id, :token_hash, :expires_at, :created_at)
    ");
    $stmt->execute([
        ':user_id' => $user['id'],
        ':token_hash' => md5($accessToken),
        ':expires_at' => $expiresAt,
        ':created_at' => $createdAt
    ]);

    $pdo->commit();
    die(json_encode(['status' => 'success', 'access_token' => $accessToken]));
} catch (Exception $e) {
    $pdo->rollBack();
    die(json_encode(['status' => 'error', 'message' => '生成令牌失败: ' . $e->getMessage()]));
}
?>