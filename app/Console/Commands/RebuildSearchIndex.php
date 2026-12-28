<?php

namespace App\Console\Commands;

use App\Jobs\IndexSearchBatchJob;
use App\Models\Core\SearchIndexBuild;
use App\Services\SearchIndexer;
use Illuminate\Console\Command;

class RebuildSearchIndex extends Command
{
    protected $signature = 'search:rebuild';
    protected $description = 'Queue a full rebuild of the site search index';

    public function handle(): int
    {
        if (SearchIndexBuild::whereIn('status', ['queued', 'building'])->exists()) {
            $this->warn('A rebuild is already in progress.');
            return self::FAILURE;
        }

        $total = 0;
        foreach (SearchIndexer::TYPES as $type) {
            $total += SearchIndexer::query($type)->count();
        }

        $build = SearchIndexBuild::create([
            'status'     => 'building',
            'total'      => $total,
            'started_at' => now(),
        ]);

        IndexSearchBatchJob::dispatch($build->id, SearchIndexer::TYPES[0]);

        $this->info("Rebuild #{$build->id} queued for {$total} items.");
        return self::SUCCESS;
    }
}
