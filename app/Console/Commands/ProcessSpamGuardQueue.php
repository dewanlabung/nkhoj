<?php

namespace App\Console\Commands;

use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Console\Command;

class ProcessSpamGuardQueue extends Command
{
    protected $signature = 'spam-guard:process-queue {--limit=100}';
    protected $description = 'Run waiting AI Spam Guard checks through fingerprint matching and the AI provider';

    public function handle(SpamGuardService $spamGuard): int
    {
        $result = $spamGuard->processQueue((int) $this->option('limit'));

        $this->info("Processed {$result['processed']}, caught {$result['caught']}, failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
