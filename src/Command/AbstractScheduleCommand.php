<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

abstract class AbstractScheduleCommand extends AbstractConfigCommand
{
    protected function configureScheduleOptions(): void
    {
        $this->configureConfigOption();
        $this->addOption(
            'interval',
            'i',
            InputOption::VALUE_REQUIRED,
            'Execution interval in minutes (1-59)',
            '5',
        );
    }

    protected function interval(InputInterface $input): int
    {
        $interval = (int) $input->getOption('interval');
        if ($interval < 1 || $interval > 59) {
            throw new \InvalidArgumentException('The interval must be between 1 and 59 minutes.');
        }

        return $interval;
    }

    protected function scheduledCommand(InputInterface $input): string
    {
        $entrypoint = $_SERVER['argv'][0] ?? '';
        if (! str_starts_with($entrypoint, '/')
            && preg_match('/^[A-Za-z]:[\\\\\\/]/', $entrypoint) !== 1) {
            $entrypoint = getcwd().DIRECTORY_SEPARATOR.$entrypoint;
        }
        $entrypoint = realpath($entrypoint) ?: $entrypoint;
        $configPath = $this->configPath($input);

        if (PHP_SAPI === 'micro') {
            return sprintf('"%s" run --config="%s"', $entrypoint, $configPath);
        }

        return sprintf('"%s" "%s" run --config="%s"', PHP_BINARY, $entrypoint, $configPath);
    }
}
