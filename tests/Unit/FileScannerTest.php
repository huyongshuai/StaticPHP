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

it('also scans English month timestamps with minutes', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root);
        $filesDirectory = $root.'/files';
        $now = (new DateTimeImmutable(
            '2021-01-19 17:30:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();

        $formatted = $filesDirectory.'/15-35-19-January-2021.zip';
        $compact = $filesDirectory.'/2021011915.zip';

        foreach ([$formatted, $compact] as $file) {
            file_put_contents($file, basename($file));
            touch($file, $now - 3600);
        }

        $files = (new FileScanner(Config::load($configPath)))->scan(null, $now);
        $formattedTimestamp = (new DateTimeImmutable(
            '2021-01-19 15:35:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();

        expect($files)
            ->toHaveCount(2)
            ->and($files[0]->name)->toBe(basename($compact))
            ->and($files[1]->name)->toBe(basename($formatted))
            ->and($files[1]->fileTimestamp)->toBe($formattedTimestamp);
    } finally {
        removeTestDirectory($root);
    }
});

it('can upload compact timestamps on a per-minute schedule', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root, [
            'watch' => [
                'timestamp_mode' => 'minute',
                'upload_delay_minutes' => 1,
            ],
        ]);
        $filesDirectory = $root.'/files';
        $now = (new DateTimeImmutable(
            '2026-07-28 13:18:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();

        $eligible = $filesDirectory.'/202607281317.txt';
        $tooRecent = $filesDirectory.'/202607281318.txt';
        $hourOnly = $filesDirectory.'/2026072813-report.txt';

        foreach ([$eligible, $tooRecent, $hourOnly] as $file) {
            file_put_contents($file, basename($file));
            touch($file, $now - 60);
        }

        $files = (new FileScanner(Config::load($configPath)))->scan(null, $now);
        $expectedTimestamp = (new DateTimeImmutable(
            '2026-07-28 13:17:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();

        expect($files)
            ->toHaveCount(1)
            ->and($files[0]->name)->toBe(basename($eligible))
            ->and($files[0]->fileTimestamp)->toBe($expectedTimestamp);
    } finally {
        removeTestDirectory($root);
    }
});

it('scans arbitrary filenames by modification time', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root, [
            'watch' => [
                'timestamp_mode' => 'modified',
                'filename_suffix_glob' => '*.LOG',
                'upload_delay_minutes' => 1,
            ],
        ]);
        $filesDirectory = $root.'/files';
        $now = (new DateTimeImmutable(
            '2026-08-05 15:00:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();

        $eligible = $filesDirectory.'/380GLD19855P0B02502632001125.LOG';
        $tooRecent = $filesDirectory.'/380GLD19855P0B02502632001126.LOG';
        $wrongExtension = $filesDirectory.'/380GLD19855P0B02502632001127.txt';
        foreach ([$eligible, $tooRecent, $wrongExtension] as $file) {
            file_put_contents($file, basename($file));
        }
        touch($eligible, $now - 61);
        touch($tooRecent, $now - 30);
        touch($wrongExtension, $now - 61);

        $files = (new FileScanner(Config::load($configPath)))->scan(null, $now);

        expect($files)
            ->toHaveCount(1)
            ->and($files[0]->name)->toBe(basename($eligible))
            ->and($files[0]->fileTimestamp)->toBe($now - 61);
    } finally {
        removeTestDirectory($root);
    }
});
