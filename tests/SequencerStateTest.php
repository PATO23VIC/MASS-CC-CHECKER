<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/SequencerState.php';

$directory = sys_get_temp_dir() . '/little-rhythm-tests-' . bin2hex(random_bytes(4));
$store = new SequencerState($directory);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$default = $store->default();
$assert(count($default['pattern']) === 4, 'default has four instruments');
$assert(count($default['pattern']['kick']) === 16, 'kick has sixteen steps');

$saved = $store->save('-100123', [
    'pattern' => $default['pattern'],
    'tempo' => 999,
    'volume' => -5,
]);
$assert($saved['tempo'] === 160, 'tempo is capped at 160');
$assert($saved['volume'] === 0, 'volume is capped at zero');

$loaded = $store->get('-100123');
$assert($loaded['tempo'] === 160, 'saved state is loaded');

$updated = $store->setSteps($loaded, 'kick', ['1', '5', '9', '13']);
$assert($updated['pattern']['kick'][0] && $updated['pattern']['kick'][12], 'setSteps enables requested steps');
$assert(count(array_filter($updated['pattern']['kick'])) === 4, 'setSteps replaces the instrument pattern');

$toggled = $store->toggleStep($updated, 'kick', 5);
$assert(!$toggled['pattern']['kick'][4], 'toggleStep disables an enabled step');
$toggled = $store->toggleStep($toggled, 'kick', 6);
$assert($toggled['pattern']['kick'][5], 'toggleStep enables a disabled step');

try {
    $store->setSteps($loaded, 'bass', ['1']);
    $assert(false, 'invalid instrument is rejected');
} catch (InvalidArgumentException) {
    $assert(true, 'invalid instrument is rejected');
}

$assert(!SequencerState::validChatId('abc'), 'invalid chat ID is rejected');
$assert(SequencerState::validChatId('-100123'), 'Telegram negative chat ID is accepted');

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
);
foreach ($files as $file) {
    if ($file->isFile()) {
        unlink($file->getPathname());
    }
}
rmdir($directory);

echo "SequencerState tests passed\n";
