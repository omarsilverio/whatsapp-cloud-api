<?php

declare(strict_types=1);

use Whatsapp\Client;
use Whatsapp\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

/** Read configuration explicitly; the library itself never reads process environment. */
$requiredEnvironment = static function (string $name): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        throw new RuntimeException('Missing environment variable: ' . $name);
    }
    return $value;
};

$client = new Client(new Config(
    $requiredEnvironment('WHATSAPP_ACCESS_TOKEN'),
    $requiredEnvironment('WHATSAPP_BUSINESS_ACCOUNT_ID'),
    $requiredEnvironment('WHATSAPP_PHONE_NUMBER_ID'),
    graphVersion: getenv('META_GRAPH_VERSION') ?: 'v27.0',
    appSecret: getenv('META_APP_SECRET') ?: null,
));

foreach ($client->templates()->all() as $template) {
    echo json_encode($template, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
