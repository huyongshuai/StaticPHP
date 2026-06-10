<?php

declare(strict_types=1);

namespace App\Command;

use App\Scheduler\ScheduleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'schedule:remove', description: 'Remove the installed scheduled task')]
final class ScheduleRemoveCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        (new ScheduleManager)->remove();
        $io->success('Scheduled task removed.');

        return Command::SUCCESS;
    }
}
