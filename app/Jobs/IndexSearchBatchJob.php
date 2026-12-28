<?php

namespace App\Jobs;

use App\Models\Core\SearchIndex;
use App\Models\Core\SearchIndexBuild;
use App\Services\SearchIndexer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Indexes one chunk of one content type, then re-dispatches itself for the
 * next chunk, or moves on to the next type in SearchIndexer::TYPES. Small,
 * self-chaining jobs so a rebuild never runs longer than the shared queue
 * worker's --max-time, and the index stays fully queryable while it runs.
 */
class IndexSearchBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $buildId,
        public string $type,
        public int $afterId = 0,
        public int $chunkSize = 200,
    ) {
    }

    public function handle(): void
    {
        $build = SearchIndexBuild::find($this->buildId);
        if (!$build || $build->status === 'failed') {
            return;
        }

        $rows = SearchIndexer::query($this->type)
            ->where('id', '>', $this->afterId)
            ->limit($this->chunkSize)
            ->get();

        foreach ($rows as $model) {
            SearchIndexer::indexOne($model, $this->type);
        }

        $build->increment('indexed', $rows->count());
        $build->update([
            'current_type'     => $this->type,
            'current_after_id' => $rows->isNotEmpty() ? $rows->last()->id : $this->afterId,
        ]);

        if ($rows->count() === $this->chunkSize) {
            self::dispatch($this->buildId, $this->type, $rows->last()->id, $this->chunkSize);
            return;
        }

        $nextType = SearchIndexer::TYPES[array_search($this->type, SearchIndexer::TYPES) + 1] ?? null;
        if ($nextType) {
            self::dispatch($this->buildId, $nextType, 0, $this->chunkSize);
            return;
        }

        // Drop anything the index still holds for a type that no longer
        // appears among eligible ids, e.g. a post unpublished mid-rebuild.
        foreach (SearchIndexer::TYPES as $type) {
            SearchIndex::where('indexable_type', $type)
                ->whereNotIn('indexable_id', SearchIndexer::query($type)->pluck('id'))
                ->delete();
        }

        $build->update(['status' => 'complete', 'finished_at' => now()]);
    }

    public function failed(\Throwable $e): void
    {
        SearchIndexBuild::find($this->buildId)?->update([
            'status' => 'failed',
            'error'  => $e->getMessage(),
        ]);
    }
}
