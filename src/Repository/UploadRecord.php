<?php

declare(strict_types=1);

namespace App\Repository;

final readonly class UploadRecord
{
    public function __construct(
        public int $id,
        public string $status,
        public int $attempts,
        public ?int $lastAttemptAt,
    ) {}
}
