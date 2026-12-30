<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Jobs\IndexSearchBatchJob;
use App\Models\Core\SearchIndexBuild;
use App\Services\SearchIndexer;
use Illuminate\Support\Facades\DB;

class SearchIndexController extends BaseAdminController
{
    /**
     * Below this many indexable items, run the whole rebuild inline in the
     * admin's own request rather than through the queue: small enough to
     * finish in a few seconds, and it means the button still works even if
     * the host's cron never got `schedule:run` wired up to drain the queue.
     */
    private const INLINE_THRESHOLD = 2000;

    public function show()
    {
        $this->requireAdmin();

        $build = SearchIndexBuild::latest('id')->first();

        $totalPosts   = 0;
        foreach (SearchIndexer::TYPES as $type) {
            $totalPosts += SearchIndexer::query($type)->count();
        }
        $indexedPosts = DB::table('search_index')->where('is_active', true)->count();

        $sizeRow = DB::selectOne(
            'SELECT (data_length + index_length) AS bytes FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            ['search_index']
        );
        $indexSizeMb = round(($sizeRow->bytes ?? 0) / 1048576, 2);

        return view('admin.search-index', [
            'build'        => $build,
            'totalPosts'   => $totalPosts,
            'indexedPosts' => $indexedPosts,
            'indexSizeMb'  => $indexSizeMb,
            'types'        => SearchIndexer::TYPES,
        ]);
    }

    public function rebuild()
    {
        $this->requireAdmin();

        $inProgress = SearchIndexBuild::whereIn('status', ['queued', 'building'])->latest('id')->first();
        if ($inProgress) {
            // A build stuck with no progress for 5+ minutes was abandoned
            // (e.g. a queue worker that never ran) — let a fresh one start
            // instead of leaving the page permanently stuck.
            if ($inProgress->updated_at->gt(now()->subMinutes(5))) {
                return back()->with('error', 'A rebuild is already in progress.');
            }
            $inProgress->update(['status' => 'failed', 'error' => 'Abandoned — no progress for 5+ minutes.']);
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

        if ($total <= self::INLINE_THRESHOLD) {
            (new IndexSearchBatchJob($build->id, SearchIndexer::TYPES[0], inline: true))->handle();
            return back()->with('success', 'Rebuild complete.');
        }

        IndexSearchBatchJob::dispatch($build->id, SearchIndexer::TYPES[0]);

        return back()->with('success', 'Rebuild started — the index stays available while it runs.');
    }
}
