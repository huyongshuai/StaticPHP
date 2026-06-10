<?php

declare(strict_types=1);

namespace App\Upload;

use App\Scanner\FileCandidate;

interface Uploader
{
    public function upload(FileCandidate $file): UploadResponse;
}
