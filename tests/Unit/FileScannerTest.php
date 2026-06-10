<?php

declare(strict_types=1);

use App\Config\Config;
use App\Scanner\FileScanner;

it('only scans completed hours inside the configured filename window', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root);
        $filesDirectory = $root.'/files';
        $now = (new DateTimeImmutable(
            '2026-06-10 12:30:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();

        $eligible = $filesDirectory.'/2026061010-report.txt';
        $currentHour = $filesDirectory.'/2026061012-report.txt';
        $outsideWindow = $filesDirectory.'/2026060110-report.txt';

        foreach ([$eligible, $currentHour, $outsideWindow] as $file) {
            file_put_contents($file, basename($file));
            touch($file, $now - 3600);
        }

        $files = (new FileScanner(Config::load($configPath)))->scan(null, $now);

        expect($files)
            ->toHaveCount(1)
            ->and($files[0]->name)->toBe(basename($eligible));
    } finally {
        removeTestDirectory($root);
    }
});
