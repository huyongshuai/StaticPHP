<?php

declare(strict_types=1);

namespace App\Upload;

use App\Config\Config;
use App\Repository\UploadRepository;
use App\Scanner\FileScanner;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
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
                    $this->archiveUploadedFile($file->path, $file->name, $record->id, $now);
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

    private function archiveUploadedFile(string $path, string $name, int $recordId, int $now): void
    {
        if ($this->config->uploadedDirectory === '') {
            return;
        }

        try {
            $date = (new DateTimeImmutable('@'.$now))
                ->setTimezone(new DateTimeZone($this->config->timezone))
                ->format('Y/m/d');
            $date = str_replace('/', DIRECTORY_SEPARATOR, $date);
            $directory = $this->config->uploadedDirectory.DIRECTORY_SEPARATOR.$date;
            if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
                throw new \RuntimeException("Unable to create uploaded directory: {$directory}");
            }

            $destination = $directory.DIRECTORY_SEPARATOR.$name;
            if (file_exists($destination)) {
                $extension = pathinfo($name, PATHINFO_EXTENSION);
                $stem = $extension === '' ? $name : substr($name, 0, -(strlen($extension) + 1));
                $destination = $directory.DIRECTORY_SEPARATOR.$stem.'.'.$recordId
                    .($extension === '' ? '' : '.'.$extension);
            }

            if (! rename($path, $destination)) {
                throw new \RuntimeException("Unable to move uploaded file to: {$destination}");
            }

            $this->writeInfo("[ARCHIVED] {$destination}");
        } catch (Throwable $exception) {
            // The remote upload has already succeeded and is recorded as such.
            // Never turn an archive failure into a retry and duplicate upload.
            $this->writeError("[ARCHIVE FAILED] {$name}: {$exception->getMessage()}");
        }
    }
}
