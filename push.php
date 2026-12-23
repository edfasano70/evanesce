<?php
require_once 'db.php';

header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') {
    if (empty($vapidPublicKey)) {
        http_response_code(500);
        echo json_encode(['error' => 'Push not configured']);
        exit;
    }
    echo json_encode(['publicKey' => $vapidPublicKey]);
    exit;
}

if ($method !== 'POST') {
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

$action = trim((string)($input['action'] ?? ''));
$roomHash = trim((string)($input['room_hash'] ?? ''));
$clientId = trim((string)($input['client_id'] ?? ''));

if (!preg_match('/\A[a-f0-9]{64}\z/', $roomHash) || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $clientId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid fields']);
    exit;
}

try {
    if ($action === 'subscribe') {
        $subscription = $input['subscription'] ?? null;
        if (!is_array($subscription)) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing subscription']);
            exit;
        }
        $endpoint = trim((string)($subscription['endpoint'] ?? ''));
        $keys = $subscription['keys'] ?? null;
        if (!is_array($keys)) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing keys']);
            exit;
        }
        $p256dh = trim((string)($keys['p256dh'] ?? ''));
        $auth = trim((string)($keys['auth'] ?? ''));

        $parts = parse_url($endpoint);
        if (
            !$endpoint ||
            !$p256dh ||
            !$auth ||
            strlen($endpoint) > 2048 ||
            strlen($p256dh) > 255 ||
            strlen($auth) > 64 ||
            !is_array($parts) ||
            ($parts['scheme'] ?? '') !== 'https' ||
            empty($parts['host'])
        ) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid subscription']);
            exit;
        }

        $endpointHash = hash('sha256', $endpoint);
        $pdo->beginTransaction();

        $delOld = $pdo->prepare("DELETE FROM push_subscriptions WHERE client_id = :client_id AND endpoint_hash != :endpoint_hash");
        $delOld->execute([
            ':client_id' => $clientId,
            ':endpoint_hash' => $endpointHash,
        ]);

        $stmt = $pdo->prepare("
            INSERT INTO push_subscriptions (room_hash, client_id, endpoint_hash, endpoint, p256dh, auth)
            VALUES (:room_hash, :client_id, :endpoint_hash, :endpoint, :p256dh, :auth)
            ON DUPLICATE KEY UPDATE
                room_hash = VALUES(room_hash),
                client_id = VALUES(client_id),
                endpoint = VALUES(endpoint),
                p256dh = VALUES(p256dh),
                auth = VALUES(auth),
                updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            ':room_hash' => $roomHash,
            ':client_id' => $clientId,
            ':endpoint_hash' => $endpointHash,
            ':endpoint' => $endpoint,
            ':p256dh' => $p256dh,
            ':auth' => $auth,
        ]);

        $pdo->commit();
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'unsubscribe') {
        $stmt = $pdo->prepare("DELETE FROM push_subscriptions WHERE room_hash = :room_hash AND client_id = :client_id");
        $stmt->execute([
            ':room_hash' => $roomHash,
            ':client_id' => $clientId,
        ]);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Push error']);
}
