<?php

declare(strict_types=1);

namespace App\Infrastructure;

final class Lock
{
    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly string $path) {}

    public function acquire(): bool
    {
        $directory = dirname($this->path);
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException("Unable to create lock directory: {$directory}");
        }

        $this->handle = fopen($this->path, 'c+');
        if ($this->handle === false) {
            throw new \RuntimeException("Unable to open lock file: {$this->path}");
        }

        return flock($this->handle, LOCK_EX | LOCK_NB);
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }
}
