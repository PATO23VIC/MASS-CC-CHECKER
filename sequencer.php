<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/src/SequencerState.php';

$chatId = trim((string) ($_GET['chat_id'] ?? ($_POST['chat_id'] ?? '')));
$syncToken = trim((string) ($_GET['sync'] ?? ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? ($_POST['sync'] ?? ''))));
if (!SequencerState::validChatId($chatId)) {
    http_response_code(400);
    echo json_encode(['error' => 'A valid chat_id is required']);
    exit;
}

$dataDirectory = trim((string) getenv('SEQUENCER_DATA_DIR'));
$store = new SequencerState($dataDirectory !== '' ? $dataDirectory : dirname(__DIR__) . '/data/sequencer');
if (!$store->validateSyncToken($chatId, $syncToken)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    echo json_encode($store->get($chatId));
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_starts_with(strtolower($contentType), 'application/json')) {
    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON']);
        exit;
    }
} else {
    $input = $_POST;
}

try {
    echo json_encode($store->save($chatId, $input));
} catch (Throwable $error) {
    http_response_code(500);
    error_log('Sequencer state failed: ' . $error->getMessage());
    echo json_encode(['error' => 'Could not save sequencer state']);
}
