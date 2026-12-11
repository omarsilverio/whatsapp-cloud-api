<?php

declare(strict_types=1);

use Whatsapp\Exception\WebhookException;
use Whatsapp\Webhook\Webhook;

require dirname(__DIR__) . '/vendor/autoload.php';

$appSecret = getenv('META_APP_SECRET');
$verifyToken = getenv('WHATSAPP_VERIFY_TOKEN');
if (!$appSecret || !$verifyToken) {
    http_response_code(500);
    exit('Webhook configuration is missing.');
}
$maxBytes = 1048576;
$webhook = new Webhook($appSecret, $verifyToken, $maxBytes);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
header('Content-Type: text/plain; charset=UTF-8');

try {
    if ($method === 'GET') {
        echo $webhook->challenge($_GET);
        exit;
    }
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Method not allowed.');
    }
    // Limit bytes at the HTTP boundary as well as inside the parser.
    $body = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($body === false || strlen($body) > $maxBytes) {
        http_response_code(413);
        exit('Payload too large.');
    }
    $signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    if (!is_string($signature)) {
        http_response_code(403);
        exit('Invalid signature.');
    }
    $payload = $webhook->parse($body, $signature);
    foreach ($payload->events() as $event) {
        // Integrate tenant validation, durable storage/queue and deduplication here.
        // Never log complete event bodies or secrets. See README before deployment.
        // This intentionally incomplete handler fails closed until persistence is implemented.
        throw new LogicException('Implement durable event handling before acknowledging delivery.');
    }
    http_response_code(200);
    echo 'EVENT_RECEIVED';
} catch (WebhookException) {
    http_response_code(403);
    echo 'Webhook verification failed.';
} catch (Throwable) {
    // A 5xx lets Meta retry after application/queue failures. Do not expose exception details.
    http_response_code(500);
    echo 'Event handling failed.';
}
