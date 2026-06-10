<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

abstract class AbstractConfigCommand extends Command
{
    protected function configureConfigOption(): void
    {
        $this->addOption(
            'config',
            'c',
            InputOption::VALUE_REQUIRED,
            'Path to the JSON configuration file',
            getenv('FILE_UPLOADER_CONFIG') ?: 'uploader.json',
        );
    }

    protected function configPath(InputInterface $input): string
    {
        $path = (string) $input->getOption('config');
        if ($path === '') {
            throw new \InvalidArgumentException('The config path cannot be empty.');
        }
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return getcwd().DIRECTORY_SEPARATOR.$path;
    }
}
