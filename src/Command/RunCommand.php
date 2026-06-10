<?php

declare(strict_types=1);

namespace App\Command;

use App\Config\Config;
use App\Infrastructure\Lock;
use App\Repository\UploadRepository;
use App\Scanner\FileScanner;
use App\Upload\HttpUploader;
use App\Upload\UploadService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'run', description: 'Scan the configured directory and upload eligible files')]
final class RunCommand extends AbstractConfigCommand
{
    protected function configure(): void
    {
        $this->configureConfigOption();
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Scan without uploading or advancing state');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $config = Config::load($this->configPath($input));
        $repository = new UploadRepository($config->databasePath);
        $lock = new Lock($config->lockPath);

        if (! $lock->acquire()) {
            $io->note('Another upload process is already running.');

            return Command::SUCCESS;
        }

        try {
            $service = new UploadService(
                $config,
                new FileScanner($config),
                $repository,
                new HttpUploader($config),
                static fn (string $message) => $io->writeln("<info>{$message}</info>"),
                static fn (string $message) => $io->writeln("<error>{$message}</error>"),
            );
            $result = $service->run((bool) $input->getOption('dry-run'));
        } finally {
            $lock->release();
        }

        $io->table(
            ['Scanned', 'Uploaded', 'Failed', 'Skipped'],
            [[$result->scanned, $result->uploaded, $result->failed, $result->skipped]],
        );

        return $result->failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
