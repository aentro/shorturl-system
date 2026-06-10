<?php
require_once '../database.php';
require_once '../utils.php';

// 接收数据
$uid = $_POST['uid'] ?? '';
$accessToken = $_POST['access_token'] ?? '';
$longUrl = $_POST['long_url'] ?? '';
$shortCode = $_POST['short_code'] ?? '';
$expiresAt = $_POST['expires_at'] ?? '';

// 验证数据
if (empty($uid) || empty($accessToken) || empty($longUrl)) {
    die(json_encode(['status' => 'error', 'message' => '缺少必要参数']));
}

// 验证URL格式
if (!filter_var($longUrl, FILTER_VALIDATE_URL)) {
    die(json_encode(['status' => 'error', 'message' => '无效的URL格式']));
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

// 检查是否已存在相同的长URL
$stmt = $pdo->prepare("SELECT short_code FROM shortlinks WHERE user_id = :user_id AND long_url = :long_url");
$stmt->execute([':user_id' => $token['id'], ':long_url' => $longUrl]);
$existingLink = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existingLink) {
    die(json_encode(['status' => 'success', 'short_url' => "https://shorturl.demo.aentro.com/{$uid}/{$existingLink['short_code']}", 'message' => '此长URL已存在对应的短链接']));
}

// 处理自定义短码
if (!empty($shortCode)) {
    // 验证短码格式
    if (!preg_match('/^[a-zA-Z0-9]{6,30}$/', $shortCode)) {
        die(json_encode(['status' => 'error', 'message' => '短码必须由6-30位大小写字母或数字组成']));
    }
} else {
    // 生成随机短码
    do {
        $shortCode = generateRandomString(6);
        $stmt = $pdo->prepare("SELECT id FROM shortlinks WHERE short_code = :short_code");
        $stmt->execute([':short_code' => $shortCode]);
    } while ($stmt->fetch());
}

// 处理有效期
if (!empty($expiresAt)) {
    // 验证日期格式
    $date = date_create_from_format('Y-m-d H:i:s', $expiresAt);
    if (!$date || $date->format('Y-m-d H:i:s') !== $expiresAt) {
        die(json_encode(['status' => 'error', 'message' => '无效的日期格式，请使用YYYY-MM-DD HH:MM:SS']));
    }
    
    // 检查是否为未来日期
    if (strtotime($expiresAt) <= time()) {
        die(json_encode(['status' => 'error', 'message' => '有效期必须是未来的日期']));
    }
}

try {
    $pdo->beginTransaction();
    
    // 检查短码是否已存在，存在则更新
    $stmt = $pdo->prepare("SELECT id FROM shortlinks WHERE user_id = :user_id AND short_code = :short_code");
    $stmt->execute([':user_id' => $token['id'], ':short_code' => $shortCode]);
    $existingCode = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existingCode) {
        $stmt = $pdo->prepare("
            UPDATE shortlinks 
            SET long_url = :long_url, 
                expires_at = :expires_at, 
                updated_at = NOW() 
            WHERE id = :id
        ");
        $stmt->execute([
            ':long_url' => $longUrl,
            ':expires_at' => $expiresAt ?: null,
            ':id' => $existingCode['id']
        ]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO shortlinks (user_id, long_url, short_code, expires_at, created_at, updated_at) 
            VALUES (:user_id, :long_url, :short_code, :expires_at, NOW(), NOW())
        ");
        $stmt->execute([
            ':user_id' => $token['id'],
            ':long_url' => $longUrl,
            ':short_code' => $shortCode,
            ':expires_at' => $expiresAt ?: null
        ]);
    }
    
    $pdo->commit();
    die(json_encode(['status' => 'success', 'short_url' => "https://shorturl.demo.aentro.com/{$uid}/{$shortCode}"]));
} catch (Exception $e) {
    $pdo->rollBack();
    die(json_encode(['status' => 'error', 'message' => '创建短链接失败: ' . $e->getMessage()]));
}
?>
    