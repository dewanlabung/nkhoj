<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Shared pieces of the content endpoints used by the Android and iOS apps. */
abstract class ContentController extends Controller
{
    use SavesOptimizedThumbnail;

    protected function paged($query, ?callable $map = null)
    {
        $page = $query->paginate(20)->withQueryString();

        return response()->json([
            'data' => $map ? array_map($map, $page->items()) : $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(), 'total' => $page->total(),
            ],
        ]);
    }

    protected function one(Model|array $item, int $status = 200)
    {
        return response()->json(['data' => $item], $status);
    }

    protected function done(string $message = 'Deleted.')
    {
        return response()->json(['message' => $message]);
    }

    /** Only the owner or an admin may change something. */
    protected function own(Model $item, string $column = 'user_id'): void
    {
        $user = request()->user();
        abort_unless((int) $item->{$column} === (int) $user->id || $user->role === 'admin', 403, 'This is not yours to change.');
    }

    /** Checks the table itself, so soft-deleted rows keep their slugs. */
    protected function slug(string $table, string $title, string $fallback): string
    {
        $base = Str::limit(Str::slug($title) ?: $fallback, 180, '');
        $slug = $base;
        for ($i = 1; DB::table($table)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    protected function image(string $field, string $folder): ?string
    {
        return request()->hasFile($field) ? $this->saveOptimizedThumbnail(request()->file($field), $folder) : null;
    }
}
