<?php

declare(strict_types=1);

namespace App\Config;

use JsonException;

final readonly class Config
{
    /**
     * @param  array<string, string>  $httpHeaders
     * @param  array<string, scalar>  $httpFields
     * @param  list<int>  $successStatusCodes
     */
    public function __construct(
        public string $watchDirectory,
        public string $dateSubdirectoryFormat,
        public string $filenamePrefix,
        public string $filenameSuffixGlob,
        public string $timezone,
        public string $timestampMode,
        public int $initialLookbackHours,
        public int $overlapHours,
        public int $maxBackfillHours,
        public int $uploadDelayMinutes,
        public int $minimumFileAgeSeconds,
        public string $databasePath,
        public string $lockPath,
        public string $uploadedDirectory,
        public string $uploadUrl,
        public string $fileField,
        public array $httpHeaders,
        public array $httpFields,
        public int $connectTimeoutSeconds,
        public int $timeoutSeconds,
        public array $successStatusCodes,
        public int $maxAttempts,
        public int $retryDelaySeconds,
    ) {}

    public static function load(string $path): self
    {
        if (! is_file($path)) {
            throw new \RuntimeException("Config file not found: {$path}. Run `file-uploader init` first.");
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \RuntimeException("Invalid JSON config: {$exception->getMessage()}", 0, $exception);
        }

        if (! is_array($data)) {
            throw new \RuntimeException('Config root must be a JSON object.');
        }

        $baseDirectory = dirname($path);
        $watch = self::section($data, 'watch');
        $state = self::section($data, 'state');
        $http = self::section($data, 'http');
        $retry = self::section($data, 'retry');

        $config = new self(
            self::absolute((string) ($watch['directory'] ?? ''), $baseDirectory),
            (string) ($watch['date_subdirectory_format'] ?? ''),
            (string) ($watch['filename_prefix'] ?? ''),
            (string) ($watch['filename_suffix_glob'] ?? '*'),
            (string) ($watch['timezone'] ?? 'UTC'),
            (string) ($watch['timestamp_mode'] ?? 'hour'),
            (int) ($watch['initial_lookback_hours'] ?? 24),
            (int) ($watch['overlap_hours'] ?? 2),
            (int) ($watch['max_backfill_hours'] ?? 168),
            (int) ($watch['upload_delay_minutes'] ?? 10),
            (int) ($watch['minimum_file_age_seconds'] ?? 60),
            self::absolute((string) ($state['database'] ?? 'data/uploads.sqlite'), $baseDirectory),
            self::absolute((string) ($state['lock'] ?? 'data/uploader.lock'), $baseDirectory),
            self::absolute((string) ($state['uploaded_directory'] ?? ''), $baseDirectory),
            (string) ($http['url'] ?? ''),
            (string) ($http['file_field'] ?? 'file'),
            self::stringMap($http['headers'] ?? []),
            self::scalarMap($http['fields'] ?? []),
            (int) ($http['connect_timeout_seconds'] ?? 10),
            (int) ($http['timeout_seconds'] ?? 120),
            array_map('intval', (array) ($http['success_status_codes'] ?? [200, 201, 204])),
            (int) ($retry['max_attempts'] ?? 5),
            (int) ($retry['delay_seconds'] ?? 300),
        );
        $config->validate();

        return $config;
    }

    private function validate(): void
    {
        if ($this->watchDirectory === '' || ! is_dir($this->watchDirectory)) {
            throw new \RuntimeException("Watch directory does not exist: {$this->watchDirectory}");
        }
        if ($this->dateSubdirectoryFormat !== '') {
            $sample = (new \DateTimeImmutable('2026-01-02'))->format($this->dateSubdirectoryFormat);
            if ($sample === ''
                || str_starts_with($sample, '/')
                || str_starts_with($sample, '\\')
                || preg_match('/(^|[\\\\\/])\.\.([\\\\\/]|$)/', $sample) === 1) {
                throw new \RuntimeException(
                    'watch.date_subdirectory_format must produce a relative directory path.',
                );
            }
        }
        if (! class_exists(\PDO::class) || ! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            throw new \RuntimeException('The pdo_sqlite extension is required.');
        }
        if (! defined('FILTER_FLAG_IPV4')) {
            throw new \RuntimeException('The filter extension is required.');
        }
        if (! function_exists('mb_substr')) {
            throw new \RuntimeException('The mbstring extension is required.');
        }
        if (! function_exists('iconv')) {
            throw new \RuntimeException('The iconv extension is required.');
        }
        if (! function_exists('mime_content_type')) {
            throw new \RuntimeException('The fileinfo extension is required.');
        }
        $url = parse_url($this->uploadUrl);
        if ($url === false
            || ! isset($url['scheme'], $url['host'])
            || ! in_array(strtolower((string) $url['scheme']), ['http', 'https'], true)) {
            throw new \RuntimeException('http.url must be a valid URL.');
        }
        if (strtolower((string) $url['scheme']) === 'https' && ! extension_loaded('openssl')) {
            throw new \RuntimeException('The openssl extension is required for HTTPS uploads.');
        }
        if ($this->initialLookbackHours < 1 || $this->maxBackfillHours < 1 || $this->overlapHours < 0) {
            throw new \RuntimeException('Watch window values are invalid.');
        }
        if (! in_array($this->timestampMode, ['hour', 'minute', 'modified'], true)) {
            throw new \RuntimeException('watch.timestamp_mode must be "hour", "minute", or "modified".');
        }
        new \DateTimeZone($this->timezone);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function section(array $data, string $key): array
    {
        $section = $data[$key] ?? [];
        if (! is_array($section)) {
            throw new \RuntimeException("Config section {$key} must be an object.");
        }

        return $section;
    }

    private static function absolute(string $path, string $baseDirectory): string
    {
        if ($path === '') {
            return '';
        }
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return $baseDirectory.DIRECTORY_SEPARATOR.$path;
    }

    /**
     * @return array<string, string>
     */
    private static function stringMap(mixed $value): array
    {
        if (! is_array($value)) {
            throw new \RuntimeException('http.headers must be an object.');
        }

        return array_map(static fn (mixed $item): string => (string) $item, $value);
    }

    /**
     * @return array<string, scalar>
     */
    private static function scalarMap(mixed $value): array
    {
        if (! is_array($value)) {
            throw new \RuntimeException('http.fields must be an object.');
        }
        foreach ($value as $item) {
            if (! is_scalar($item)) {
                throw new \RuntimeException('http.fields values must be scalar.');
            }
        }

        /** @var array<string, scalar> $value */
        return $value;
    }
}
