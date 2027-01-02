<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Services\NepaliPostConverter;
use App\Models\Blog\Post;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Nepali conversion: lists the English posts, rewrites the ticked ones in
 * Nepali at the same address (English kept as a backup), gives each an
 * official-notice thumbnail drawn in the browser, and lists trashed posts so
 * they can be brought back.
 */
class NepaliConversionController extends BaseAdminController
{
    use SavesOptimizedThumbnail;

    public function index()
    {
        $this->requireAdmin();

        $english = collect();
        Post::with('category:id,name_en')->withCount(['comments', 'reactions'])
            ->where(fn ($q) => $q->whereNull('post_format')->orWhere('post_format', '!=', 'recipe'))
            ->orderByDesc('id')
            ->chunk(200, function ($posts) use (&$english) {
                $english = $english->merge($posts->filter(fn (Post $p) => NepaliPostConverter::isEnglish($p)));
            });

        $converted = DB::table('post_language_backups')->whereNull('restored_at')->pluck('post_id')->unique();
        $recent = Post::with('category:id,name_en')->whereIn('id', $converted)->latest('updated_at')->limit(50)->get();
        $trashed = Post::onlyTrashed()->latest('deleted_at')->limit(100)->get(['id', 'title', 'slug', 'status', 'deleted_at']);

        return view('admin.nepali-conversion', compact('english', 'recent', 'trashed'));
    }

    public function convert(Post $post, NepaliPostConverter $converter)
    {
        $this->requireAdmin();
        @set_time_limit(120);

        if (!NepaliPostConverter::isEnglish($post)) {
            return response()->json(['ok' => false, 'message' => 'This post is not in English any more.'], 422);
        }
        if ($error = $converter->convert($post)) {
            return response()->json(['ok' => false, 'message' => $error], 422);
        }
        $this->flushPostCaches();
        $post->refresh();

        return response()->json([
            'ok' => true, 'id' => $post->id, 'title' => $post->title, 'url' => '/posts/' . $post->slug,
            'label' => $post->category?->name_ne ?: $post->category?->name_en,
        ]);
    }

    /** The official-notice thumbnail the page drew in the browser (Nepali needs the browser's text shaping). */
    public function thumbnail(Request $request, Post $post)
    {
        $this->requireAdmin();
        $request->validate(['thumbnail' => 'required|image|max:4096']);

        $post->update(['thumbnail_url' => $this->saveOptimizedThumbnail($request->file('thumbnail'), 'posts')]);
        $this->flushPostCaches();

        return response()->json(['ok' => true, 'thumbnail_url' => $post->thumbnail_url]);
    }

    public function restoreEnglish(Post $post, NepaliPostConverter $converter)
    {
        $this->requireAdmin();
        $done = $converter->restoreEnglish($post);
        $this->flushPostCaches();

        return back()->with($done ? 'success' : 'error', $done ? 'The English version is back.' : 'No English backup was found for that post.');
    }

    /** Moves the ticked English posts to the trash. They can be brought back below. */
    public function trash(Request $request)
    {
        $this->requireAdmin();
        $ids = array_map('intval', (array) $request->input('ids', []));
        $count = Post::whereIn('id', $ids)->get()->each->delete()->count();
        $this->flushPostCaches();

        return back()->with('success', "{$count} post(s) moved to the trash.");
    }

    public function restoreTrashed(int $id)
    {
        $this->requireAdmin();
        Post::onlyTrashed()->findOrFail($id)->restore();
        $this->flushPostCaches();

        return back()->with('success', 'The post is back.');
    }
}
