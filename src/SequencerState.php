<?php

declare(strict_types=1);

final class SequencerState
{
    private const INSTRUMENTS = ['kick', 'snare', 'hat', 'clap'];
    private const DEFAULT_TEMPO = 110;
    private const DEFAULT_VOLUME = 75;

    public function __construct(private readonly string $directory)
    {
    }

    public function default(): array
    {
        return [
            'pattern' => [
                'kick' => [true, false, false, false, true, false, false, false, true, false, false, false, true, false, false, false],
                'snare' => [false, false, false, false, true, false, false, false, false, false, false, false, true, false, false, false],
                'hat' => [true, false, true, false, true, false, true, false, true, false, true, false, true, false, true, false],
                'clap' => [false, false, false, false, false, false, false, false, true, false, false, false, false, false, false, false],
            ],
            'tempo' => self::DEFAULT_TEMPO,
            'volume' => self::DEFAULT_VOLUME,
        ];
    }

    public function get(string $chatId): array
    {
        $path = $this->path($chatId);
        if (!is_file($path)) {
            return $this->default();
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $this->normalize($decoded) : $this->default();
    }

    public function save(string $chatId, array $state): array
    {
        $state = $this->normalize($state);
        $this->ensureDirectory();
        $path = $this->path($chatId);
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock sequencer state');
        }
        try {
            $temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
            $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($json === false || file_put_contents($temporary, $json, LOCK_EX) === false) {
                @unlink($temporary);
                throw new RuntimeException('Could not write sequencer state');
            }
            if (!rename($temporary, $path)) {
                @unlink($temporary);
                throw new RuntimeException('Could not save sequencer state');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $state;
    }

    public function update(string $chatId, callable $change): array
    {
        $this->ensureDirectory();
        $path = $this->path($chatId);
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock sequencer state');
        }
        try {
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            $state = is_array($decoded) ? $this->normalize($decoded) : $this->default();
            $state = $this->normalize($change($state));
            $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
            if ($json === false || file_put_contents($temporary, $json, LOCK_EX) === false) {
                @unlink($temporary);
                throw new RuntimeException('Could not write sequencer state');
            }
            if (!rename($temporary, $path)) {
                @unlink($temporary);
                throw new RuntimeException('Could not save sequencer state');
            }
            return $state;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function getOrCreateSyncToken(string $chatId): string
    {
        $this->ensureDirectory();
        $path = rtrim($this->directory, '/') . '/token-' . hash('sha256', $chatId) . '.token';
        $lockPath = $path . '.lock';
        $lock = fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock synchronization token');
        }
        try {
            if (is_file($path)) {
                $existing = trim((string) file_get_contents($path));
                if (preg_match('/^[a-f0-9]{64}$/', $existing) === 1) {
                    return $existing;
                }
            }
            $token = bin2hex(random_bytes(32));
            if (file_put_contents($path, $token, LOCK_EX) === false) {
                throw new RuntimeException('Could not create synchronization token');
            }
            chmod($path, 0600);
            return $token;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function validateSyncToken(string $chatId, string $token): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return false;
        }
        $path = rtrim($this->directory, '/') . '/token-' . hash('sha256', $chatId) . '.token';
        if (!is_file($path)) {
            return false;
        }
        $expected = trim((string) file_get_contents($path));
        return hash_equals($expected, $token);
    }

    public function randomize(array $state): array
    {
        foreach (self::INSTRUMENTS as $instrument) {
            $probability = $instrument === 'hat' ? 0.62 : ($instrument === 'kick' ? 0.24 : 0.15);
            for ($step = 0; $step < 16; $step++) {
                $state['pattern'][$instrument][$step] = mt_rand() / mt_getrandmax() < $probability;
            }
        }
        return $state;
    }

    public function clear(array $state): array
    {
        foreach (self::INSTRUMENTS as $instrument) {
            $state['pattern'][$instrument] = array_fill(0, 16, false);
        }
        return $state;
    }

    public function toggleStep(array $state, string $instrument, int $step): array
    {
        if (!in_array($instrument, ['kick', 'snare', 'hat', 'clap'], true)) {
            throw new InvalidArgumentException('Instrument must be kick, snare, hat or clap');
        }
        if ($step < 1 || $step > 16) {
            throw new InvalidArgumentException('Step must be a number from 1 to 16');
        }
        $state['pattern'][$instrument][$step - 1] = !$state['pattern'][$instrument][$step - 1];
        return $state;
    }

    public function normalize(array $state): array
    {
        $defaults = $this->default();
        $pattern = $state['pattern'] ?? [];
        foreach (self::INSTRUMENTS as $instrument) {
            $steps = $pattern[$instrument] ?? $defaults['pattern'][$instrument];
            if (!is_array($steps)) {
                $steps = $defaults['pattern'][$instrument];
            }
            $normalized = [];
            for ($step = 0; $step < 16; $step++) {
                $normalized[] = filter_var($steps[$step] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            $defaults['pattern'][$instrument] = $normalized;
        }

        $tempo = filter_var($state['tempo'] ?? self::DEFAULT_TEMPO, FILTER_VALIDATE_INT);
        $volume = filter_var($state['volume'] ?? self::DEFAULT_VOLUME, FILTER_VALIDATE_INT);
        $defaults['tempo'] = is_int($tempo) ? max(70, min(160, $tempo)) : self::DEFAULT_TEMPO;
        $defaults['volume'] = is_int($volume) ? max(0, min(100, $volume)) : self::DEFAULT_VOLUME;
        return $defaults;
    }

    public function setSteps(array $state, string $instrument, array $steps): array
    {
        if (!in_array($instrument, self::INSTRUMENTS, true)) {
            throw new InvalidArgumentException('Instrument must be kick, snare, hat or clap');
        }
        $state['pattern'][$instrument] = array_fill(0, 16, false);
        foreach ($steps as $step) {
            if (!filter_var($step, FILTER_VALIDATE_INT) || (int) $step < 1 || (int) $step > 16) {
                throw new InvalidArgumentException('Steps must be numbers from 1 to 16');
            }
            $state['pattern'][$instrument][(int) $step - 1] = true;
        }
        return $state;
    }

    public static function validChatId(string $chatId): bool
    {
        return preg_match('/^-?\d{1,20}$/', $chatId) === 1;
    }

    private function path(string $chatId): string
    {
        if (!self::validChatId($chatId)) {
            throw new InvalidArgumentException('Invalid chat ID');
        }
        $hash = hash('sha256', $chatId);
        return rtrim($this->directory, '/') . '/' . $hash . '.json';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Could not create sequencer state directory');
        }
    }
}
