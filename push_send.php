<?php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

function evanesce_push_configured(array $vapid): bool
{
    return !empty($vapid['publicKey']) && !empty($vapid['privateKey']) && !empty($vapid['subject']);
}

function evanesce_notify_room(PDO $pdo, string $roomHash, string $senderClientId, array $vapid): void
{
    if (!evanesce_push_configured($vapid)) {
        return;
    }

    try {
        if ($senderClientId !== '') {
            $stmt = $pdo->prepare("
                SELECT endpoint, p256dh, auth
                FROM push_subscriptions
                WHERE room_hash = :room_hash AND client_id != :client_id
            ");
            $stmt->execute([
                ':room_hash' => $roomHash,
                ':client_id' => $senderClientId,
            ]);
        } else {
            $stmt = $pdo->prepare("
                SELECT endpoint, p256dh, auth
                FROM push_subscriptions
                WHERE room_hash = :room_hash
            ");
            $stmt->execute([':room_hash' => $roomHash]);
        }

        $subscriptions = $stmt->fetchAll();
        if (!$subscriptions) {
            return;
        }

        $webPush = new WebPush(
            [
                'VAPID' => [
                    'subject' => $vapid['subject'],
                    'publicKey' => $vapid['publicKey'],
                    'privateKey' => $vapid['privateKey'],
                ],
            ],
            [
                'TTL' => 600,
                'urgency' => 'high',
            ],
            5,
            [],
            new \Psr\Log\NullLogger()
        );

        foreach ($subscriptions as $row) {
            $subscription = Subscription::create([
                'endpoint' => $row['endpoint'],
                'keys' => [
                    'p256dh' => $row['p256dh'],
                    'auth' => $row['auth'],
                ],
            ]);
            $webPush->queueNotification($subscription, json_encode(['type' => 'new_message']));
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $endpointHash = hash('sha256', $report->getEndpoint());
                $del = $pdo->prepare("DELETE FROM push_subscriptions WHERE endpoint_hash = :endpoint_hash");
                $del->execute([':endpoint_hash' => $endpointHash]);
            }
        }
    } catch (Throwable $e) {
    }
}
