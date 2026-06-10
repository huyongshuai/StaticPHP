<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'init', description: 'Create an example configuration file')]
final class InitCommand extends AbstractConfigCommand
{
    protected function configure(): void
    {
        $this->configureConfigOption();
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite an existing configuration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = $this->configPath($input);

        if (is_file($path) && ! $input->getOption('force')) {
            $io->error("Config already exists: {$path}. Use --force to overwrite.");

            return Command::FAILURE;
        }

        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            $io->error("Unable to create directory: {$directory}");

            return Command::FAILURE;
        }

        $template = file_get_contents(dirname(__DIR__, 2).'/resources/uploader.example.json');
        if ($template === false || file_put_contents($path, $template) === false) {
            $io->error("Unable to write config: {$path}");

            return Command::FAILURE;
        }

        $io->success("Created config: {$path}");

        return Command::SUCCESS;
    }
}
