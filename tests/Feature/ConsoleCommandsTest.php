<?php

declare(strict_types=1);

use App\Application;
use App\Config\Config;
use App\Repository\UploadRepository;
use Symfony\Component\Console\Tester\CommandTester;

it('creates an example configuration', function (): void {
    $root = createTemporaryDirectory();

    try {
        $path = $root.'/generated/uploader.json';
        $tester = new CommandTester((new Application)->find('init'));
        $tester->execute(['--config' => $path]);

        expect($tester->getStatusCode())->toBe(0)
            ->and($tester->getDisplay())->toContain('Created config')
            ->and($path)->toBeFile();
    } finally {
        removeTestDirectory($root);
    }
});

it('shows upload status', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root);
        $config = Config::load($configPath);
        new UploadRepository($config->databasePath);

        $tester = new CommandTester((new Application)->find('status'));
        $tester->execute(['--config' => $configPath]);

        expect($tester->getStatusCode())->toBe(0)
            ->and($tester->getDisplay())
            ->toContain('Uploaded')
            ->toContain('Last scan');
    } finally {
        removeTestDirectory($root);
    }
});

it('previews a scheduler entry with the selected interval', function (): void {
    $root = createTemporaryDirectory();

    try {
        $configPath = createTestConfig($root);
        $tester = new CommandTester((new Application)->find('schedule:show'));
        $tester->execute([
            '--config' => $configPath,
            '--interval' => '7',
        ]);

        $expectedInterval = PHP_OS_FAMILY === 'Windows' ? '/MO 7' : '*/7';

        expect($tester->getStatusCode())->toBe(0)
            ->and($tester->getDisplay())->toContain($expectedInterval);
    } finally {
        removeTestDirectory($root);
    }
});
