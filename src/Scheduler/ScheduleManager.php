<?php

declare(strict_types=1);

namespace App\Scheduler;

final class ScheduleManager
{
    private const NAME = 'StaticPHPFileUploader';

    private const MARKER = '# static-php-file-uploader';

    public function preview(string $command, int $interval): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return sprintf(
                'schtasks /Create /F /SC MINUTE /MO %d /TN "%s" /TR "%s"',
                $interval,
                self::NAME,
                str_replace('"', '\\"', $command),
            );
        }

        return sprintf('*/%d * * * * %s %s', $interval, $command, self::MARKER);
    }

    public function install(string $command, int $interval): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->run(sprintf(
                'schtasks /Create /F /SC MINUTE /MO %d /TN "%s" /TR "%s"',
                $interval,
                self::NAME,
                str_replace('"', '\\"', $command),
            ));

            return;
        }

        $current = $this->readCrontab();
        $lines = array_values(array_filter(
            preg_split('/\R/', $current) ?: [],
            static fn (string $line): bool => ! str_contains($line, self::MARKER) && $line !== '',
        ));
        $lines[] = $this->preview($command, $interval);
        $this->writeCrontab(implode(PHP_EOL, $lines).PHP_EOL);
    }

    public function remove(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->run(sprintf('schtasks /Delete /F /TN "%s"', self::NAME));

            return;
        }

        $lines = array_values(array_filter(
            preg_split('/\R/', $this->readCrontab()) ?: [],
            static fn (string $line): bool => ! str_contains($line, self::MARKER) && $line !== '',
        ));
        $this->writeCrontab($lines === [] ? '' : implode(PHP_EOL, $lines).PHP_EOL);
    }

    private function readCrontab(): string
    {
        $output = [];
        $exitCode = 0;
        exec('crontab -l 2>/dev/null', $output, $exitCode);

        return $exitCode === 0 ? implode(PHP_EOL, $output) : '';
    }

    private function writeCrontab(string $content): void
    {
        $process = proc_open('crontab -', [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new \RuntimeException('Unable to start crontab.');
        }
        fwrite($pipes[0], $content);
        fclose($pipes[0]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new \RuntimeException('Unable to update crontab: '.trim($error));
        }
    }

    private function run(string $command): void
    {
        passthru($command, $exitCode);
        if ($exitCode !== 0) {
            throw new \RuntimeException("Command failed with exit code {$exitCode}.");
        }
    }
}
