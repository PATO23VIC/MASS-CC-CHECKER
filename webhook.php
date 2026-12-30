<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/src/SequencerState.php';
require_once __DIR__ . '/src/TelegramBot.php';
require_once __DIR__ . '/src/env.php';

loadLocalEnvironment(__DIR__ . '/.env');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$token = trim((string) getenv('TELEGRAM_BOT_TOKEN'));
$webhookSecret = trim((string) getenv('TELEGRAM_WEBHOOK_SECRET'));
if ($token === '') {
    http_response_code(503);
    echo json_encode(['error' => 'Telegram bot is not configured']);
    exit;
}
if ($webhookSecret === '') {
    http_response_code(503);
    echo json_encode(['error' => 'Telegram webhook secret is not configured']);
    exit;
}

$providedSecret = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if (!hash_equals($webhookSecret, $providedSecret)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$body = file_get_contents('php://input');
if ($body !== false && strlen($body) > 1048576) {
    http_response_code(413);
    echo json_encode(['error' => 'Update is too large']);
    exit;
}
$update = json_decode($body ?: '', true);
if (!is_array($update)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid update']);
    exit;
}

try {
    $dataDirectory = trim((string) getenv('SEQUENCER_DATA_DIR'));
    $state = new SequencerState($dataDirectory !== '' ? $dataDirectory : dirname(__DIR__) . '/data/sequencer');
    $bot = new TelegramBot($token, $state);
    $bot->handle($update);
    echo json_encode(['ok' => true]);
} catch (Throwable $error) {
    error_log('Telegram webhook failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Webhook processing failed']);
}
