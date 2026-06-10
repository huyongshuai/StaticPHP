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

if (! is_file($root.'/vendor/autoload.php')) {
    fwrite(STDERR, 'Run `composer install` first.'.PHP_EOL);
    exit(1);
}

if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0755, true)) {
    fwrite(STDERR, 'Unable to create build directory.'.PHP_EOL);
    exit(1);
}

if (is_file($outputFile)) {
    unlink($outputFile);
}

$phar = new Phar($outputFile);
$phar->startBuffering();

foreach (['src', 'vendor'] as $directory) {
    $path = $root.'/'.$directory;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $localPath = substr($file->getPathname(), strlen($root) + 1);
        $phar->addFile($file->getPathname(), $localPath);
    }
}

$stub = <<<'PHP'
#!/usr/bin/env php
<?php

Phar::mapPhar('app.phar');
require 'phar://app.phar/vendor/autoload.php';
exit((new App\Application())->run($argv));

__HALT_COMPILER();
PHP;

$phar->setStub($stub);
$phar->stopBuffering();
chmod($outputFile, 0755);

fwrite(STDOUT, sprintf('Built %s (%d bytes)%s', $outputFile, filesize($outputFile), PHP_EOL));
