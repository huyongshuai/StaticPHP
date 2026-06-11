<?php

declare(strict_types=1);

namespace App\Scheduler;

final class ScheduleManager
{
    private const NAME = 'StaticPHPFileUploader';

    private const MARKER = '# static-php-file-uploader';

    public function __construct(private readonly string $osFamily = PHP_OS_FAMILY) {}

    public function preview(string $command, int $interval): string
    {
        if ($this->osFamily === 'Windows') {
            return sprintf(
                "& schtasks.exe /Create /F /SC MINUTE /MO %d /TN '%s' /TR %s",
                $interval,
                self::NAME,
                $this->quotePowerShell($command),
            );
        }

        return sprintf('*/%d * * * * %s %s', $interval, $command, self::MARKER);
    }

    public function install(string $command, int $interval): void
    {
        if ($this->osFamily === 'Windows') {
            $this->run([
                'schtasks.exe',
                '/Create',
                '/F',
                '/SC',
                'MINUTE',
                '/MO',
                (string) $interval,
                '/TN',
                self::NAME,
                '/TR',
                $command,
            ]);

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
        if ($this->osFamily === 'Windows') {
            $this->run(['schtasks.exe', '/Delete', '/F', '/TN', self::NAME]);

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

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): void
    {
        $process = proc_open(
            $command,
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            options: ['bypass_shell' => true],
        );
        if (! is_resource($process)) {
            throw new \RuntimeException('Unable to start schtasks.exe.');
        }

        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($output !== '') {
            fwrite(STDOUT, $output);
        }
        if ($exitCode !== 0) {
            throw new \RuntimeException(sprintf(
                'schtasks.exe failed with exit code %d: %s',
                $exitCode,
                trim($error),
            ));
        }
    }

    private function quotePowerShell(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
}
