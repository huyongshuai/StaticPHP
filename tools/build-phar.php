<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$outputDirectory = $root.'/build';
$outputFile = $outputDirectory.'/app.phar';

if (! class_exists(Phar::class)) {
    fwrite(STDERR, 'The phar extension is required.'.PHP_EOL);
    exit(1);
}

if ((bool) ini_get('phar.readonly')) {
    fwrite(STDERR, 'Run this script with phar.readonly=0.'.PHP_EOL);
    exit(1);
}

if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0755, true)) {
    fwrite(STDERR, 'Unable to create build directory.'.PHP_EOL);
    exit(1);
}

$composerCommand = sprintf(
    'composer dump-autoload --working-dir=%s --no-dev --no-scripts --no-interaction --optimize',
    escapeshellarg($root),
);
passthru($composerCommand, $composerExitCode);
if ($composerExitCode !== 0 || ! is_file($root.'/vendor/autoload.php')) {
    fwrite(STDERR, 'Unable to generate production Composer autoload files.'.PHP_EOL);
    exit(1);
}

try {
    if (is_file($outputFile)) {
        unlink($outputFile);
    }

    $phar = new Phar($outputFile);
    $phar->startBuffering();

    foreach (['src', 'resources'] as $directory) {
        addDirectory($phar, $root.'/'.$directory, $directory);
    }
    addDirectory($phar, $root.'/vendor/composer', 'vendor/composer');
    $phar->addFile($root.'/vendor/autoload.php', 'vendor/autoload.php');

    $lock = json_decode(
        (string) file_get_contents($root.'/composer.lock'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    foreach ($lock['packages'] ?? [] as $package) {
        $packageDirectory = $root.'/vendor/'.$package['name'];
        if (is_dir($packageDirectory)) {
            addDirectory($phar, $packageDirectory, 'vendor/'.$package['name']);
        }
    }

    $stub = <<<'PHP'
#!/usr/bin/env php
<?php

Phar::mapPhar('app.phar');
require 'phar://app.phar/vendor/autoload.php';
exit((new App\Application())->run());

__HALT_COMPILER();
PHP;

    $phar->setStub($stub);
    $phar->stopBuffering();
    chmod($outputFile, 0755);
} finally {
    passthru(sprintf(
        'composer dump-autoload --working-dir=%s --no-scripts --no-interaction',
        escapeshellarg($root),
    ), $restoreExitCode);
    if ($restoreExitCode !== 0) {
        fwrite(STDERR, 'Warning: unable to restore development Composer autoload files.'.PHP_EOL);
    }
}

fwrite(STDOUT, sprintf('Built %s (%d bytes)%s', $outputFile, filesize($outputFile), PHP_EOL));

function addDirectory(Phar $phar, string $directory, string $target): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $relativePath = substr($file->getPathname(), strlen($directory) + 1);
        $phar->addFile($file->getPathname(), $target.'/'.$relativePath);
    }
}
