<?php

declare(strict_types=1);

namespace App\Scanner;

final readonly class FileCandidate
{
    public function __construct(
        public string $path,
        public string $name,
        public int $size,
        public int $modifiedAt,
        public int $fileTimestamp,
    ) {}
}
