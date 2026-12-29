<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must run from the command line\n");
    exit(1);
}

require_once dirname(__DIR__) . '/src/env.php';
loadLocalEnvironment(dirname(__DIR__) . '/.env');

$token = trim((string) getenv('TELEGRAM_BOT_TOKEN'));
$secret = trim((string) getenv('TELEGRAM_WEBHOOK_SECRET'));
$publicUrl = rtrim(trim((string) getenv('APP_PUBLIC_URL')), '/');

if ($token === '' || $secret === '' || $publicUrl === '') {
    fwrite(STDERR, "Set TELEGRAM_BOT_TOKEN, TELEGRAM_WEBHOOK_SECRET and APP_PUBLIC_URL\n");
    exit(1);
}
if (!str_starts_with($publicUrl, 'https://')) {
    fwrite(STDERR, "APP_PUBLIC_URL must use HTTPS for a Telegram webhook\n");
    exit(1);
}

$webhookUrl = $publicUrl . '/webhook.php';
$api = 'https://api.telegram.org/bot' . $token;

$call = static function (string $url, array $payload): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $decoded = is_string($response) ? json_decode($response, true) : null;
    return is_array($decoded) ? $decoded : [];
};

$result = $call($api . '/setWebhook', [
    'url' => $webhookUrl,
    'secret_token' => $secret,
    'allowed_updates' => ['message', 'callback_query'],
]);
if (($result['ok'] ?? false) !== true) {
    fwrite(STDERR, 'Webhook registration failed: ' . ($result['description'] ?? 'Unknown error') . "\n");
    exit(1);
}

$result = $call($api . '/setMyCommands', [
    'commands' => [
        ['command' => 'start', 'description' => 'Mostrar ayuda'],
        ['command' => 'status', 'description' => 'Ver patrón actual'],
        ['command' => 'random', 'description' => 'Generar ritmo aleatorio'],
        ['command' => 'clear', 'description' => 'Vaciar el patrón'],
        ['command' => 'tempo', 'description' => 'Cambiar tempo BPM'],
        ['command' => 'volume', 'description' => 'Cambiar volumen'],
        ['command' => 'set', 'description' => 'Activar pasos de un instrumento'],
        ['command' => 'toggle', 'description' => 'Alternar un paso'],
        ['command' => 'export', 'description' => 'Exportar patrón JSON'],
    ],
]);
if (($result['ok'] ?? false) !== true) {
    fwrite(STDERR, 'Command registration failed: ' . ($result['description'] ?? 'Unknown error') . "\n");
    exit(1);
}

echo "Telegram webhook and commands registered\n";
