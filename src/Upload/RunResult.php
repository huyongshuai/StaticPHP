<?php

declare(strict_types=1);

namespace App\Upload;

final readonly class RunResult
{
    public function __construct(
        public int $scanned,
        public int $uploaded,
        public int $failed,
        public int $skipped,
    ) {}
}
