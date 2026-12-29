<?php

declare(strict_types=1);

final class TelegramBot
{
    public function __construct(
        private readonly string $token,
        private readonly SequencerState $state
    ) {
    }

    public function handle(array $update): void
    {
        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            $this->handleCallback($update['callback_query']);
            return;
        }

        $message = $update['message'] ?? null;
        if (!is_array($message)) {
            return;
        }
        $chatId = (string) ($message['chat']['id'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));
        if (!SequencerState::validChatId($chatId) || $text === '') {
            return;
        }

        $parts = preg_split('/\s+/', $text, 3) ?: [];
        $command = strtolower(strtok($parts[0] ?? '', '@') ?: '');
        $argument = trim(substr($text, strlen($parts[0] ?? '')));

        switch ($command) {
            case '/start':
            case '/help':
                $this->sendHelp($chatId);
                break;
            case '/status':
            case '/pattern':
                $this->sendStatus($chatId);
                break;
            case '/random':
                $this->state->update($chatId, fn (array $state): array => $this->state->randomize($state));
                $this->sendStatus($chatId, 'Nuevo ritmo generado.');
                break;
            case '/clear':
                $this->state->update($chatId, fn (array $state): array => $this->state->clear($state));
                $this->sendStatus($chatId, 'Patrón limpiado.');
                break;
            case '/tempo':
                $this->setTempo($chatId, $argument);
                break;
            case '/set':
                $this->setSteps($chatId, $argument);
                break;
            case '/export':
                $this->sendExport($chatId);
                break;
            default:
                $this->sendMessage($chatId, "Comando no reconocido. Usa /help para ver las opciones.");
        }
    }

    private function handleCallback(array $callback): void
    {
        $chatId = (string) ($callback['message']['chat']['id'] ?? '');
        $callbackId = (string) ($callback['id'] ?? '');
        $data = (string) ($callback['data'] ?? '');
        if (!SequencerState::validChatId($chatId)) {
            return;
        }

        if ($data === 'random') {
            $this->state->update($chatId, fn (array $state): array => $this->state->randomize($state));
            $this->sendStatus($chatId, 'Nuevo ritmo generado.');
        } elseif ($data === 'clear') {
            $this->state->update($chatId, fn (array $state): array => $this->state->clear($state));
            $this->sendStatus($chatId, 'Patrón limpiado.');
        } elseif ($data === 'status') {
            $this->sendStatus($chatId);
        }

        if ($callbackId !== '') {
            $this->call('answerCallbackQuery', ['callback_query_id' => $callbackId]);
        }
    }

    private function setTempo(string $chatId, string $argument): void
    {
        if (!preg_match('/^\d{2,3}$/', $argument)) {
            $this->sendMessage($chatId, 'Uso: /tempo 110. El rango válido es 70–160 BPM.');
            return;
        }
        $tempo = (int) $argument;
        if ($tempo < 70 || $tempo > 160) {
            $this->sendMessage($chatId, 'El tempo debe estar entre 70 y 160 BPM.');
            return;
        }
        $this->state->update($chatId, function (array $state) use ($tempo): array {
            $state['tempo'] = $tempo;
            return $state;
        });
        $this->sendStatus($chatId, "Tempo actualizado a {$tempo} BPM.");
    }

    private function setSteps(string $chatId, string $argument): void
    {
        $fields = preg_split('/[\s,]+/', trim($argument)) ?: [];
        $instrument = strtolower($fields[0] ?? '');
        $steps = array_slice($fields, 1);
        if ($instrument === '' || $steps === []) {
            $this->sendMessage($chatId, 'Uso: /set kick 1 5 9 13');
            return;
        }
        try {
            $this->state->update($chatId, function (array $state) use ($instrument, $steps): array {
                return $this->state->setSteps($state, $instrument, $steps);
            });
            $this->sendStatus($chatId, 'Patrón actualizado.');
        } catch (InvalidArgumentException $error) {
            $this->sendMessage($chatId, $error->getMessage());
        }
    }

    private function sendHelp(string $chatId): void
    {
        $text = "Little Rhythm Bot\n\n"
            . "/status - ver el estado\n"
            . "/random - ritmo aleatorio\n"
            . "/clear - vaciar patrón\n"
            . "/tempo 110 - cambiar BPM\n"
            . "/set kick 1,5,9,13 - activar pasos\n"
            . "/export - obtener el patrón JSON";
        $this->sendMessage($chatId, $text, [
            'inline_keyboard' => [[
                ['text' => 'Estado', 'callback_data' => 'status'],
                ['text' => 'Aleatorio', 'callback_data' => 'random'],
                ['text' => 'Limpiar', 'callback_data' => 'clear'],
            ]],
        ]);
    }

    private function sendStatus(string $chatId, ?string $prefix = null): void
    {
        $state = $this->state->get($chatId);
        $lines = [];
        foreach (['kick', 'snare', 'hat', 'clap'] as $instrument) {
            $enabled = [];
            foreach ($state['pattern'][$instrument] as $index => $active) {
                if ($active) {
                    $enabled[] = (string) ($index + 1);
                }
            }
            $lines[] = strtoupper($instrument) . ': ' . ($enabled === [] ? '—' : implode(' ', $enabled));
        }

        $text = ($prefix !== null ? $prefix . "\n\n" : '')
            . "Tempo: {$state['tempo']} BPM\n"
            . "Volumen: {$state['volume']}%\n\n"
            . implode("\n", $lines)
            . "\n\nWeb: " . $this->webUrl($chatId);

        $this->sendMessage($chatId, $text, [
            'inline_keyboard' => [[
                ['text' => 'Estado', 'callback_data' => 'status'],
                ['text' => 'Aleatorio', 'callback_data' => 'random'],
                ['text' => 'Limpiar', 'callback_data' => 'clear'],
            ]],
        ]);
    }

    private function sendExport(string $chatId): void
    {
        $json = json_encode($this->state->get($chatId), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $this->sendMessage($chatId, "```\n" . ($json ?: '{}') . "\n```", null, 'Markdown');
    }

    private function webUrl(string $chatId): string
    {
        $base = rtrim((string) getenv('APP_PUBLIC_URL'), '/');
        if ($base === '') {
            return 'Configura APP_PUBLIC_URL';
        }
        $token = $this->state->getOrCreateSyncToken($chatId);
        return $base . '/?chat_id=' . rawurlencode($chatId)
            . '&sync=' . rawurlencode($token);
    }

    private function sendMessage(string $chatId, string $text, ?array $keyboard = null, ?string $parseMode = null): void
    {
        $payload = ['chat_id' => $chatId, 'text' => $text];
        if ($parseMode !== null) {
            $payload['parse_mode'] = $parseMode;
        }
        if ($keyboard !== null) {
            $payload['reply_markup'] = $keyboard;
        }
        $this->call('sendMessage', $payload);
    }

    private function call(string $method, array $payload): array
    {
        $url = 'https://api.telegram.org/bot' . $this->token . '/' . $method;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        if ($response === false) {
            curl_close($ch);
            throw new RuntimeException('Telegram API request failed');
        }
        curl_close($ch);
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : [];
    }
}
