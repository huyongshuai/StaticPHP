<?php

declare(strict_types=1);

use App\Scheduler\ScheduleManager;

it('renders a PowerShell-safe Windows scheduled task command', function (): void {
    $command = '"D:\web project\file-uploader.exe" run --config="D:\web project\uploader.json"';

    expect((new ScheduleManager('Windows'))->preview($command, 5))
        ->toBe(
            "& schtasks.exe /Create /F /SC MINUTE /MO 5 /TN 'StaticPHPFileUploader' "
            .'/TR \'"D:\web project\file-uploader.exe" run --config="D:\web project\uploader.json"\'',
        );
});
