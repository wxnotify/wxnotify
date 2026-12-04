<?php

namespace App\Console\Commands;

use App\Actions\Releases\CheckForNewRelease;
use Illuminate\Console\Command;

class CheckForNewReleaseCommand extends Command
{
    protected $signature = 'releases:check';

    protected $description = 'Ask GitHub for the latest WxNotify release';

    public function handle(CheckForNewRelease $checkForNewRelease): int
    {
        $checkForNewRelease();

        return self::SUCCESS;
    }
}
