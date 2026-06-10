<?php

declare(strict_types=1);

namespace App\Upload;

use App\Config\Config;
use App\Repository\UploadRepository;
use App\Scanner\FileScanner;
use Closure;
use Throwable;

final class UploadService
{
    public function __construct(
        private readonly Config $config,
        private readonly FileScanner $scanner,
        private readonly UploadRepository $repository,
        private readonly Uploader $uploader,
        private readonly ?Closure $info = null,
        private readonly ?Closure $error = null,
    ) {}

    public function run(bool $dryRun = false, ?int $now = null): RunResult
    {
        $now ??= time();
        $files = $this->scanner->scan($this->repository->lastScanAt(), $now);
        $uploaded = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($files as $file) {
            $record = $this->repository->register($file);
            if ($record->status === 'uploaded') {
                $skipped++;

                continue;
            }
            if ($record->attempts >= $this->config->maxAttempts) {
                $skipped++;

                continue;
            }
            if ($record->lastAttemptAt !== null
                && $record->lastAttemptAt > $now - $this->config->retryDelaySeconds) {
                $skipped++;

                continue;
            }
            if ($dryRun) {
                $this->writeInfo("[DRY RUN] {$file->path}");
                $skipped++;

                continue;
            }

            $this->repository->markUploading($record->id);
            try {
                $response = $this->uploader->upload($file);
                if ($response->successful) {
                    $this->repository->markUploaded($record->id, $response->httpStatus, $response->body);
                    $this->writeInfo("[UPLOADED] {$file->name}");
                    $uploaded++;
                } else {
                    $message = $response->error !== ''
                        ? $response->error
                        : "HTTP {$response->httpStatus}";
                    $this->repository->markFailed(
                        $record->id,
                        $response->httpStatus ?: null,
                        $message,
                        $response->body,
                    );
                    $this->writeError("[FAILED] {$file->name}: {$message}");
                    $failed++;
                }
            } catch (Throwable $exception) {
                $this->repository->markFailed($record->id, null, $exception->getMessage());
                $this->writeError("[FAILED] {$file->name}: {$exception->getMessage()}");
                $failed++;
            }
        }

        if (! $dryRun) {
            $this->repository->setLastScanAt($now);
        }

        return new RunResult(count($files), $uploaded, $failed, $skipped);
    }

    private function writeInfo(string $message): void
    {
        if ($this->info !== null) {
            ($this->info)($message);
        }
    }

    private function writeError(string $message): void
    {
        if ($this->error !== null) {
            ($this->error)($message);
        }
    }
}
