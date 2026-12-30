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
 *
 * $inline lets a small rebuild run its whole chunk chain synchronously, in
 * the admin's own request, instead of depending on the scheduled queue
 * worker ever picking it up — see SearchIndexController::rebuild().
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
        public bool $inline = false,
    ) {
    }

    public function handle(): void
    {
        if ($this->processChunk()) {
            return;
        }

        $this->next($this->type, $this->afterId);
    }

    /**
     * Index exactly one chunk at (type, afterId), then advance $this->type /
     * $this->afterId to wherever the rebuild should resume next. Returns
     * true once the whole rebuild is complete (or was abandoned), false if
     * there's more work left.
     */
    private function processChunk(): bool
    {
        $build = SearchIndexBuild::find($this->buildId);
        if (!$build || $build->status === 'failed') {
            return true;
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
            $this->afterId = $rows->last()->id;
            return false;
        }

        $nextType = SearchIndexer::TYPES[array_search($this->type, SearchIndexer::TYPES) + 1] ?? null;
        if ($nextType) {
            $this->type = $nextType;
            $this->afterId = 0;
            return false;
        }

        // Drop anything the index still holds for a type that no longer
        // appears among eligible ids, e.g. a post unpublished mid-rebuild.
        foreach (SearchIndexer::TYPES as $type) {
            SearchIndex::where('indexable_type', $type)
                ->whereNotIn('indexable_id', SearchIndexer::query($type)->pluck('id'))
                ->delete();
        }

        $build->update(['status' => 'complete', 'finished_at' => now()]);

        return true;
    }

    /** Continue to the next chunk/type, inline (same request) or via the queue, matching how this job itself was started. */
    private function next(string $type, int $afterId): void
    {
        if ($this->inline) {
            (new self($this->buildId, $type, $afterId, $this->chunkSize, inline: true))->handle();
            return;
        }

        self::dispatch($this->buildId, $type, $afterId, $this->chunkSize);
    }

    /**
     * Build or continue the index for up to $budgetSeconds, inline, without
     * ever touching the queue. Used by the HTTP cronjob endpoint
     * (CronjobController), which has no separate worker process to depend
     * on — so a big rebuild makes steady progress a little at a time on
     * every cron ping instead of needing a queue worker to ever run.
     */
    public static function runBudget(int $budgetSeconds = 15): void
    {
        $build = SearchIndexBuild::whereIn('status', ['queued', 'building'])->latest('id')->first();

        if (!$build) {
            if (!SearchIndexer::needsRebuild()) {
                return;
            }

            $total = 0;
            foreach (SearchIndexer::TYPES as $type) {
                $total += SearchIndexer::query($type)->count();
            }

            $build = SearchIndexBuild::create(['status' => 'building', 'total' => $total, 'started_at' => now()]);
        }

        $job = new self(
            $build->id,
            $build->current_type ?: SearchIndexer::TYPES[0],
            $build->current_after_id ?: 0,
            200,
            inline: true,
        );

        $deadline = microtime(true) + $budgetSeconds;
        while (microtime(true) < $deadline) {
            if ($job->processChunk()) {
                return;
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        SearchIndexBuild::find($this->buildId)?->update([
            'status' => 'failed',
            'error'  => $e->getMessage(),
        ]);
    }
}
