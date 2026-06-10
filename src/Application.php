<?php

declare(strict_types=1);

namespace App;

use App\Command\InitCommand;
use App\Command\RunCommand;
use App\Command\ScheduleInstallCommand;
use App\Command\ScheduleRemoveCommand;
use App\Command\ScheduleShowCommand;
use App\Command\StatusCommand;
use Symfony\Component\Console\Application as SymfonyApplication;

final class Application extends SymfonyApplication
{
    public const NAME = 'file-uploader';

    public const VERSION = '1.1.0';

    public function __construct()
    {
        parent::__construct(self::NAME, self::VERSION);

        $this->addCommands([
            new InitCommand,
            new RunCommand,
            new StatusCommand,
            new ScheduleShowCommand,
            new ScheduleInstallCommand,
            new ScheduleRemoveCommand,
        ]);
    }
}
