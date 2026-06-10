<?php
require_once '../database.php';
require_once '../utils.php';

// 接收数据
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';
$icid = $_POST['icid'] ?? '';

// 验证数据
if (empty($username) || empty($password) || empty($icid)) {
    die(json_encode(['status' => 'error', 'message' => '缺少必要参数']));
}

// 验证邀请码
$stmt = $pdo->prepare("SELECT id FROM invite_codes WHERE code = :code AND used_by IS NULL");
$stmt->execute([':code' => $icid]);
$inviteCode = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$inviteCode) {
    die(json_encode(['status' => 'error', 'message' => '无效或已使用的邀请码']));
}

// 检查用户名是否已存在
$stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username");
$stmt->execute([':username' => $username]);
if ($stmt->fetch()) {
    die(json_encode(['status' => 'error', 'message' => '用户名已存在']));
}

// 生成用户UID
do {
    $uid = generateRandomString(6);
    $stmt = $pdo->prepare("SELECT id FROM users WHERE uid = :uid");
    $stmt->execute([':uid' => $uid]);
} while ($stmt->fetch());

try {
    $pdo->beginTransaction();
    
    // 创建用户
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("
        INSERT INTO users (username, password_hash, uid, created_at) 
        VALUES (:username, :password_hash, :uid, NOW())
    ");
    $stmt->execute([
        ':username' => $username,
        ':password_hash' => $passwordHash,
        ':uid' => $uid
    ]);
    $userId = $pdo->lastInsertId();
    
    // 标记邀请码为已使用
    $stmt = $pdo->prepare("UPDATE invite_codes SET used_by = :used_by, used_at = NOW() WHERE id = :id");
    $stmt->execute([':used_by' => $userId, ':id' => $inviteCode['id']]);
    
    $pdo->commit();
    die(json_encode(['status' => 'success', 'message' => '注册成功', 'uid' => $uid]));
} catch (Exception $e) {
    $pdo->rollBack();
    die(json_encode(['status' => 'error', 'message' => '注册失败: ' . $e->getMessage()]));
}
?>