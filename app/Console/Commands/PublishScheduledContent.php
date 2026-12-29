<?php

namespace App\Console\Commands;

use App\Support\EditorialPublication;
use Illuminate\Console\Command;

class PublishScheduledContent extends Command
{
    protected $signature = 'content:publish-scheduled';

    protected $description = 'Publish editorial content whose scheduled time has arrived';

    public function handle(): int
    {
        $published = EditorialPublication::publishDueScheduled();

        $this->info("Published {$published} scheduled ".($published === 1 ? 'record' : 'records').'.');

        return self::SUCCESS;
    }
}