<?php

namespace App\Console\Commands;

use App\Services\Hashtags;
use Illuminate\Console\Command;

class SendHashtagSummaries extends Command
{
    protected $signature = 'hashtags:summary';
    protected $description = 'Send the daily or weekly hashtag summaries that are due';

    public function handle(Hashtags $hashtags): int
    {
        $this->info($hashtags->sendSummaries() . ' summaries sent.');

        return self::SUCCESS;
    }
}
