<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$roomHash = trim((string)($_GET['room_hash'] ?? ''));
$senderId = trim((string)($_GET['sender_id'] ?? ''));

if (!$roomHash || !$senderId) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing parameters']);
    exit;
}

if (!preg_match('/\A[a-f0-9]{64}\z/', $roomHash) || strlen($senderId) > 36) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid parameters']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id, ciphertext, iv
        FROM ephemeral_messages
        WHERE room_hash = :room_hash AND sender_id != :sender_id
        ORDER BY id ASC
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([
        ':room_hash' => $roomHash,
        ':sender_id' => $senderId,
    ]);

    $msg = $stmt->fetch();

    if ($msg) {
        $del = $pdo->prepare("DELETE FROM ephemeral_messages WHERE id = :id");
        $del->execute([':id' => $msg['id']]);
        $pdo->commit();

        echo json_encode([
            'has_message' => true,
            'ciphertext'  => $msg['ciphertext'],
            'iv'          => $msg['iv'],
        ]);
    } else {
        $pdo->commit();
        echo json_encode(['has_message' => false]);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Poll error']);
}
