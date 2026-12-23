<?php
require_once 'db.php';
require_once __DIR__ . '/push_send.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

$roomHash   = trim((string)($input['room_hash'] ?? ''));
$senderId   = trim((string)($input['sender_id'] ?? ''));
$clientId   = trim((string)($input['client_id'] ?? ''));
$ciphertext = trim((string)($input['ciphertext'] ?? ''));
$iv         = trim((string)($input['iv'] ?? ''));

if (!$roomHash || !$senderId || !$ciphertext || !$iv) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required fields']);
    exit;
}

if (
    !preg_match('/\A[a-f0-9]{64}\z/', $roomHash) ||
    strlen($senderId) > 36 ||
    ($clientId !== '' && !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $clientId)) ||
    strlen($iv) > 64 ||
    strlen($ciphertext) > 5000000
) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid fields']);
    exit;
}

if (base64_decode($ciphertext, true) === false || base64_decode($iv, true) === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload encoding']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO ephemeral_messages (room_hash, sender_id, ciphertext, iv, expires_at)
        VALUES (:room_hash, :sender_id, :ciphertext, :iv, DATE_ADD(NOW(), INTERVAL 10 MINUTE))
    ");

    $stmt->execute([
        ':room_hash'  => $roomHash,
        ':sender_id'  => $senderId,
        ':ciphertext' => $ciphertext,
        ':iv'         => $iv,
    ]);

    echo json_encode(['status' => 'ok']);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    evanesce_notify_room($pdo, $roomHash, $clientId, [
        'publicKey' => $vapidPublicKey,
        'privateKey' => $vapidPrivateKey,
        'subject' => $vapidSubject,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Send error']);
}
