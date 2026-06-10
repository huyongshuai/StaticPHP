<?php

declare(strict_types=1);

namespace App\Command;

use App\Config\Config;
use App\Repository\UploadRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'status', description: 'Show upload state and statistics')]
final class StatusCommand extends AbstractConfigCommand
{
    protected function configure(): void
    {
        $this->configureConfigOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $config = Config::load($this->configPath($input));
        $status = (new UploadRepository($config->databasePath))->status();

        $io->definitionList(
            ['Database' => $config->databasePath],
            ['Uploaded' => (string) $status['uploaded']],
            ['Failed' => (string) $status['failed']],
            ['Pending' => (string) $status['pending']],
            ['Last scan' => $status['last_scan_at'] ?? 'never'],
        );

        return Command::SUCCESS;
    }
}
