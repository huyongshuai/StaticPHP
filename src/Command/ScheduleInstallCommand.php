<?php

declare(strict_types=1);

namespace App\Command;

use App\Scheduler\ScheduleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'schedule:install', description: 'Install a cron or Windows scheduled task')]
final class ScheduleInstallCommand extends AbstractScheduleCommand
{
    protected function configure(): void
    {
        $this->configureScheduleOptions();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        (new ScheduleManager)->install(
            $this->scheduledCommand($input),
            $this->interval($input),
        );
        $io->success('Scheduled task installed.');

        return Command::SUCCESS;
    }
}
