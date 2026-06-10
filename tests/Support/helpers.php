<?php

declare(strict_types=1);

function createTemporaryDirectory(): string
{
    $directory = sys_get_temp_dir().'/file-uploader-test-'.bin2hex(random_bytes(4));
    mkdir($directory, 0755, true);

    return $directory;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function createTestConfig(string $root, array $overrides = []): string
{
    $filesDirectory = $root.'/files';
    if (! is_dir($filesDirectory)) {
        mkdir($filesDirectory, 0755, true);
    }

    $config = [
        'watch' => [
            'directory' => $filesDirectory,
            'timezone' => 'Asia/Shanghai',
            'initial_lookback_hours' => 4,
            'overlap_hours' => 1,
            'max_backfill_hours' => 24,
            'upload_delay_minutes' => 10,
            'minimum_file_age_seconds' => 0,
        ],
        'state' => [
            'database' => $root.'/data/uploads.sqlite',
            'lock' => $root.'/data/uploader.lock',
        ],
        'http' => [
            'url' => 'https://example.com/upload',
        ],
        'retry' => [
            'max_attempts' => 3,
            'delay_seconds' => 0,
        ],
    ];

    foreach ($overrides as $section => $values) {
        $config[$section] = array_replace($config[$section] ?? [], $values);
    }

    $path = $root.'/uploader.json';
    file_put_contents($path, json_encode($config, JSON_THROW_ON_ERROR));

    return $path;
}

function removeTestDirectory(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($directory);
}
