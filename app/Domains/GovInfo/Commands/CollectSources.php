<?php

namespace App\Domains\GovInfo\Commands;

use App\Domains\GovInfo\Models\CollectionLog;
use App\Domains\GovInfo\Models\InformationSource;
use App\Domains\GovInfo\Services\Collector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Run by the scheduler: collects the switched-on sources that are due. */
class CollectSources extends Command
{
    public const LAST_RUN = 'gov:collect:last-run';

    protected $signature = 'gov:collect {--limit=5 : Most sources in one run}';

    protected $description = 'Collect new notices from the government sources that are due';

    public function handle(Collector $collector): int
    {
        Cache::forever(self::LAST_RUN, now()->toIso8601String());
        $started = microtime(true);

        $due = InformationSource::where('enabled', true)->whereIn('adapter', ['rss', 'atom'])->whereNotNull('endpoint_url')
            ->orderBy('priority')->orderBy('last_checked_at')->get()
            ->filter(fn (InformationSource $s) => self::isDue($s))
            ->take((int) $this->option('limit'));

        $host = null;
        foreach ($due as $source) {
            // Leave the rest for the next run so a slow site cannot hold up the scheduler.
            if (microtime(true) - $started > 40) {
                break;
            }
            $next = parse_url($source->endpoint_url, PHP_URL_HOST);
            if ($next === $host && !app()->runningUnitTests()) {
                sleep(2);
            }
            $host = $next;
            $log = $collector->collect($source);
            $this->info("{$source->key}: {$log->status}, {$log->added} new, {$log->changed} changed" . ($log->message ? " ({$log->message})" : ''));
        }

        CollectionLog::where('created_at', '<', now()->subDays(60))->delete();

        return self::SUCCESS;
    }

    /** After failures the wait doubles each time, up to a day. */
    public static function isDue(InformationSource $source): bool
    {
        if (!$source->last_checked_at) {
            return true;
        }
        $wait = $source->poll_minutes * (2 ** min(6, $source->consecutive_failures));

        return $source->last_checked_at->addMinutes(min($wait, max(1440, $source->poll_minutes)))->lte(now()->addMinute());
    }
}
