<?php

declare(strict_types=1);

namespace App\Repository;

use App\Scanner\FileCandidate;
use PDO;

final class UploadRepository
{
    private PDO $pdo;

    public function __construct(string $databasePath)
    {
        $directory = dirname($databasePath);
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException("Unable to create state directory: {$directory}");
        }

        $this->pdo = new PDO('sqlite:'.$databasePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->migrate();
    }

    public function register(FileCandidate $file): UploadRecord
    {
        $statement = $this->pdo->prepare(
            'INSERT OR IGNORE INTO uploads
                (path, filename, size, modified_at, file_timestamp, status, attempts, created_at, updated_at)
             VALUES
                (:path, :filename, :size, :modified_at, :file_timestamp, "pending", 0, :now, :now)'
        );
        $statement->execute([
            'path' => $file->path,
            'filename' => $file->name,
            'size' => $file->size,
            'modified_at' => $file->modifiedAt,
            'file_timestamp' => $file->fileTimestamp,
            'now' => time(),
        ]);

        $query = $this->pdo->prepare(
            'SELECT id, status, attempts, last_attempt_at
             FROM uploads WHERE path = :path AND size = :size AND modified_at = :modified_at'
        );
        $query->execute([
            'path' => $file->path,
            'size' => $file->size,
            'modified_at' => $file->modifiedAt,
        ]);
        $row = $query->fetch();
        if ($row === false) {
            throw new \RuntimeException("Unable to register file: {$file->path}");
        }

        return new UploadRecord(
            (int) $row['id'],
            (string) $row['status'],
            (int) $row['attempts'],
            $row['last_attempt_at'] === null ? null : (int) $row['last_attempt_at'],
        );
    }

    public function markUploading(int $id): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE uploads
             SET status = "uploading", attempts = attempts + 1, last_attempt_at = :now, updated_at = :now
             WHERE id = :id'
        );
        $statement->execute(['id' => $id, 'now' => time()]);
    }

    public function markUploaded(int $id, int $httpStatus, string $response): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE uploads
             SET status = "uploaded", uploaded_at = :now, http_status = :http_status,
                 response = :response, error = NULL, updated_at = :now
             WHERE id = :id'
        );
        $statement->execute([
            'id' => $id,
            'now' => time(),
            'http_status' => $httpStatus,
            'response' => $this->truncate($response),
        ]);
    }

    public function markFailed(int $id, ?int $httpStatus, string $error, string $response = ''): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE uploads
             SET status = "failed", http_status = :http_status, error = :error,
                 response = :response, updated_at = :now
             WHERE id = :id'
        );
        $statement->execute([
            'id' => $id,
            'http_status' => $httpStatus,
            'error' => $this->truncate($error),
            'response' => $this->truncate($response),
            'now' => time(),
        ]);
    }

    public function lastScanAt(): ?int
    {
        $value = $this->pdo->query("SELECT value FROM metadata WHERE key = 'last_scan_at'")->fetchColumn();

        return $value === false ? null : (int) $value;
    }

    public function setLastScanAt(int $timestamp): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO metadata (key, value) VALUES ("last_scan_at", :value)
             ON CONFLICT(key) DO UPDATE SET value = excluded.value'
        );
        $statement->execute(['value' => (string) $timestamp]);
    }

    /**
     * @return array{uploaded: int, failed: int, pending: int, last_scan_at: ?string}
     */
    public function status(): array
    {
        $counts = ['uploaded' => 0, 'failed' => 0, 'pending' => 0];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS total FROM uploads GROUP BY status') as $row) {
            $status = $row['status'] === 'uploading' ? 'pending' : $row['status'];
            if (isset($counts[$status])) {
                $counts[$status] += (int) $row['total'];
            }
        }
        $lastScanAt = $this->lastScanAt();

        return $counts + [
            'last_scan_at' => $lastScanAt === null ? null : date(DATE_ATOM, $lastScanAt),
        ];
    }

    private function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS uploads (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                path TEXT NOT NULL,
                filename TEXT NOT NULL,
                size INTEGER NOT NULL,
                modified_at INTEGER NOT NULL,
                file_timestamp INTEGER NOT NULL,
                status TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                last_attempt_at INTEGER,
                uploaded_at INTEGER,
                http_status INTEGER,
                response TEXT,
                error TEXT,
                created_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL,
                UNIQUE(path, size, modified_at)
            )'
        );
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS uploads_status_idx ON uploads(status, last_attempt_at)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS uploads_timestamp_idx ON uploads(file_timestamp)');
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS metadata (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            )'
        );
    }

    private function truncate(string $value): string
    {
        return mb_substr($value, 0, 4000);
    }
}
