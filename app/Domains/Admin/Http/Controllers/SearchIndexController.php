<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Jobs\IndexSearchBatchJob;
use App\Models\Core\SearchIndexBuild;
use App\Services\SearchIndexer;
use Illuminate\Support\Facades\DB;

class SearchIndexController extends BaseAdminController
{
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

        if (SearchIndexBuild::whereIn('status', ['queued', 'building'])->exists()) {
            return back()->with('error', 'A rebuild is already in progress.');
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

        return back()->with('success', 'Rebuild started — the index stays available while it runs.');
    }
}
