<?php

declare(strict_types=1);

namespace App\Scanner;

use App\Config\Config;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class FileScanner
{
    public function __construct(private readonly Config $config) {}

    /**
     * @return list<FileCandidate>
     *
     * @throws \DateInvalidTimeZoneException
     */
    public function scan(?int $lastScanAt, ?int $now = null): array
    {
        $now ??= time();
        $timezone = new DateTimeZone($this->config->timezone);
        $minuteMode = $this->config->timestampMode === 'minute';
        $modifiedMode = $this->config->timestampMode === 'modified';
        // Hour mode waits for the named hour to finish. Minute mode waits from
        // the exact minute encoded in the filename. Modified mode uses mtime.
        $eligibilityCutoff = $now - $this->config->uploadDelayMinutes * 60;

        if ($modifiedMode) {
            return $this->scanByModifiedTime($lastScanAt, $eligibilityCutoff, $now, $timezone);
        }

        $endInstant = (new DateTimeImmutable(
            '@'.($eligibilityCutoff - ($minuteMode ? 0 : 3600))
        ))
            ->setTimezone($timezone);
        $end = $endInstant->setTime((int) $endInstant->format('H'), 0);

        $initialStart = $now - $this->config->initialLookbackHours * 3600;
        $resumeStart = $lastScanAt === null
            ? $initialStart
            : $lastScanAt - $this->config->overlapHours * 3600;
        $boundedStart = max($resumeStart, $now - $this->config->maxBackfillHours * 3600);
        $startInstant = (new DateTimeImmutable('@'.$boundedStart))->setTimezone($timezone);
        $start = $startInstant->setTime((int) $startInstant->format('H'), 0);

        $files = [];
        for ($hour = $start; $hour <= $end; $hour = $hour->add(new DateInterval('PT1H'))) {
            $timestamp = $hour->format('YmdH');
            $compactTimestampGlob = $minuteMode ? $timestamp.'[0-5][0-9]' : $timestamp;
            $watchDirectory = $this->watchDirectoryFor($hour);
            $globs = [
                $watchDirectory.DIRECTORY_SEPARATOR
                    .$this->config->filenamePrefix.$compactTimestampGlob
                    .$this->config->filenameSuffixGlob => $minuteMode,
                $watchDirectory.DIRECTORY_SEPARATOR
                    .$this->config->filenamePrefix.$hour->format('H-')
                    .'??'.$hour->format('-d-F-Y').$this->config->filenameSuffixGlob => true,
            ];

            foreach ($globs as $glob => $hasMinutes) {
                foreach (glob($glob, GLOB_NOSORT) ?: [] as $path) {
                    if (! is_file($path)) {
                        continue;
                    }

                    $modifiedAt = (int) filemtime($path);
                    if ($modifiedAt > $now - $this->config->minimumFileAgeSeconds) {
                        continue;
                    }

                    $name = basename($path);
                    $fileTimestamp = $hour->getTimestamp();
                    if ($hasMinutes) {
                        $minuteOffset = str_contains(
                            substr($name, strlen($this->config->filenamePrefix), 5),
                            '-',
                        )
                            ? strlen($this->config->filenamePrefix) + 3
                            : strlen($this->config->filenamePrefix) + 10;
                        $minute = substr($name, $minuteOffset, 2);
                        if (preg_match('/^\d{2}$/', $minute) !== 1 || (int) $minute > 59) {
                            continue;
                        }
                        $fileTimestamp = $hour->setTime(
                            (int) $hour->format('H'),
                            (int) $minute,
                        )->getTimestamp();
                        if ($minuteMode && $fileTimestamp > $eligibilityCutoff) {
                            continue;
                        }
                    } else {
                        $offset = strlen($this->config->filenamePrefix);
                        if (substr($name, $offset, 10) !== $timestamp) {
                            continue;
                        }
                    }

                    $files[$path] = new FileCandidate(
                        $path,
                        $name,
                        (int) filesize($path),
                        $modifiedAt,
                        $fileTimestamp,
                    );
                }
            }
        }

        uasort($files, static fn (FileCandidate $left, FileCandidate $right): int => [$left->fileTimestamp, $left->name] <=> [$right->fileTimestamp, $right->name]
        );

        return array_values($files);
    }

    /**
     * Scan the inbox rather than historical date prefixes. This mode is meant
     * to be paired with uploaded_directory so successfully uploaded files are
     * moved out and the inbox remains small.
     *
     * @return list<FileCandidate>
     */
    private function scanByModifiedTime(
        ?int $lastScanAt,
        int $eligibilityCutoff,
        int $now,
        DateTimeZone $timezone,
    ): array {
        $files = [];
        $directories = [$this->config->watchDirectory];

        if ($this->config->dateSubdirectoryFormat !== '') {
            $initialStart = $now - $this->config->initialLookbackHours * 3600;
            $resumeStart = $lastScanAt === null
                ? $initialStart
                : $lastScanAt - $this->config->overlapHours * 3600;
            $boundedStart = max($resumeStart, $now - $this->config->maxBackfillHours * 3600);
            $start = (new DateTimeImmutable('@'.$boundedStart))->setTimezone($timezone)->setTime(0, 0);
            $end = (new DateTimeImmutable('@'.$now))->setTimezone($timezone)->setTime(0, 0);
            $directories = [];

            for ($day = $start; $day <= $end; $day = $day->add(new DateInterval('P1D'))) {
                $directories[] = $this->watchDirectoryFor($day);
            }
        }

        foreach ($directories as $directory) {
            $glob = $directory.DIRECTORY_SEPARATOR
                .$this->config->filenamePrefix.$this->config->filenameSuffixGlob;

            foreach (glob($glob, GLOB_NOSORT) ?: [] as $path) {
                if (! is_file($path)) {
                    continue;
                }

                $modifiedAt = (int) filemtime($path);
                if ($modifiedAt > $eligibilityCutoff
                    || $modifiedAt > $now - $this->config->minimumFileAgeSeconds) {
                    continue;
                }

                $files[] = new FileCandidate(
                    $path,
                    basename($path),
                    (int) filesize($path),
                    $modifiedAt,
                    $modifiedAt,
                );
            }
        }

        usort($files, static fn (FileCandidate $left, FileCandidate $right): int => [$left->fileTimestamp, $left->name] <=> [$right->fileTimestamp, $right->name]
        );

        return $files;
    }

    private function watchDirectoryFor(DateTimeImmutable $date): string
    {
        if ($this->config->dateSubdirectoryFormat === '') {
            return $this->config->watchDirectory;
        }

        $subdirectory = $date->format($this->config->dateSubdirectoryFormat);
        $subdirectory = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subdirectory);

        return $this->config->watchDirectory.DIRECTORY_SEPARATOR.$subdirectory;
    }
}
