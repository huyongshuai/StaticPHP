<?php

declare(strict_types=1);

use App\Config\Config;
use App\Repository\UploadRepository;
use App\Scanner\FileCandidate;
use App\Scanner\FileScanner;
use App\Upload\Uploader;
use App\Upload\UploadResponse;
use App\Upload\UploadService;

it('uploads a stable file fingerprint only once', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root, [
            'watch' => ['overlap_hours' => 3],
        ]);
        $config = Config::load($configPath);
        $now = (new DateTimeImmutable(
            '2026-06-10 12:30:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();
        $file = $root.'/files/2026061010-report.txt';
        file_put_contents($file, 'payload');
        touch($file, $now - 3600);

        $uploader = new class implements Uploader
        {
            public int $calls = 0;

            public function upload(FileCandidate $file): UploadResponse
            {
                $this->calls++;

                return new UploadResponse(true, 201, '{"ok":true}', '');
            }
        };
        $repository = new UploadRepository($config->databasePath);
        $service = new UploadService(
            $config,
            new FileScanner($config),
            $repository,
            $uploader,
        );

        $first = $service->run(false, $now);
        $second = $service->run(false, $now + 60);

        expect($first->uploaded)->toBe(1)
            ->and($second->uploaded)->toBe(0)
            ->and($second->skipped)->toBe(1)
            ->and($uploader->calls)->toBe(1)
            ->and($repository->status()['uploaded'])->toBe(1);
    } finally {
        unset($service, $repository);
        gc_collect_cycles();
        removeTestDirectory($root);
    }
});

it('moves uploaded arbitrary filenames out of the scan directory', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root, [
            'watch' => [
                'timestamp_mode' => 'modified',
                'filename_suffix_glob' => '*.LOG',
                'upload_delay_minutes' => 0,
            ],
            'state' => [
                'uploaded_directory' => $root.'/uploaded',
            ],
        ]);
        $config = Config::load($configPath);
        $now = (new DateTimeImmutable(
            '2026-08-05 15:00:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();
        $name = '380GLD19855P0B02502632001125.LOG';
        $file = $root.'/files/'.$name;
        file_put_contents($file, 'payload');
        touch($file, $now - 60);

        $uploader = new class implements Uploader
        {
            public int $calls = 0;

            public function upload(FileCandidate $file): UploadResponse
            {
                $this->calls++;

                return new UploadResponse(true, 201, '{"ok":true}', '');
            }
        };
        $repository = new UploadRepository($config->databasePath);
        $service = new UploadService(
            $config,
            new FileScanner($config),
            $repository,
            $uploader,
        );

        $first = $service->run(false, $now);
        $second = $service->run(false, $now + 60);
        $archived = $root.'/uploaded/2026/08/05/'.$name;

        expect($first->uploaded)->toBe(1)
            ->and($second->scanned)->toBe(0)
            ->and($uploader->calls)->toBe(1)
            ->and(is_file($file))->toBeFalse()
            ->and(is_file($archived))->toBeTrue();
    } finally {
        unset($service, $repository);
        gc_collect_cycles();
        removeTestDirectory($root);
    }
});
