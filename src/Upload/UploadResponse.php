<?php

declare(strict_types=1);

namespace App\Upload;

final readonly class UploadResponse
{
    public function __construct(
        public bool $successful,
        public int $httpStatus,
        public string $body,
        public string $error,
    ) {}
}
