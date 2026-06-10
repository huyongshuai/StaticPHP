<?php

declare(strict_types=1);

namespace App\Command;

use App\Scheduler\ScheduleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'schedule:show', description: 'Preview the platform scheduler entry')]
final class ScheduleShowCommand extends AbstractScheduleCommand
{
    protected function configure(): void
    {
        $this->configureScheduleOptions();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->writeln((new ScheduleManager)->preview(
            $this->scheduledCommand($input),
            $this->interval($input),
        ));

        return Command::SUCCESS;
    }
}
