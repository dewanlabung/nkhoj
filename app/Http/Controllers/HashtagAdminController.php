<?php

namespace App\Http\Controllers;

use App\Models\Blog\Tag;
use App\Services\Hashtags;
use App\Services\TagAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HashtagAdminController extends Controller
{
    public function __construct(private Hashtags $hashtags) {}

    private function allow(array $roles = ['admin', 'editor']): void
    {
        abort_unless(auth()->check() && in_array(auth()->user()->role, $roles), 403);
    }

    public function index(Request $request, TagAnalytics $analytics)
    {
        $this->allow();
        $filter = $request->query('filter');
        $column = ['featured' => 'is_featured', 'auto' => 'auto_follow', 'blocked' => 'is_blocked'][$filter] ?? null;
        $q = trim((string) $request->query('q'));

        return view('admin.hashtags.index', [
            'filter' => $filter, 'q' => $q,
            'report' => $analytics->report($request->query('days') == 30 ? 30 : 7),
            'tags' => $this->hashtags->withNumbers()
                ->when($column, fn ($query) => $query->where($column, true))
                ->when($q !== '', fn ($query) => $query->where('name_en', 'like', '%' . addcslashes($q, '%_\\') . '%'))
                ->orderByDesc('followers_total')->orderByDesc('posts_total')->paginate(20)->withQueryString(),
            'stats' => [
                'Followed hashtags' => DB::table('tag_follows')->distinct()->count('tag_id'),
                'Members following' => DB::table('tag_follows')->distinct()->count('user_id'),
                'Total follows' => DB::table('tag_follows')->count(),
                'Featured' => Tag::where('is_featured', true)->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow();
        $data = $request->validate(['name' => 'required|string|max:50']);
        $tag = Hashtags::findOrCreate($data['name']);

        return back()->with($tag ? 'success' : 'error', $tag ? "#{$tag->name} is ready." : 'Use letters or numbers in the name.');
    }

    public function update(Request $request, int $id)
    {
        $this->allow();
        $data = $request->validate(['name_en' => 'required|string|max:50', 'name_ne' => 'nullable|string|max:50']);
        $error = Hashtags::rename(Tag::findOrFail($id), $data['name_en'], $data['name_ne'] ?? null);

        return back()->with($error ? 'error' : 'success', $error ?? 'Hashtag updated.');
    }

    public function bulk(Request $request)
    {
        $this->allow();
        $data = $request->validate([
            'ids' => 'required|array', 'ids.*' => 'integer',
            'action' => 'required|in:feature,unfeature,auto,unauto,block,unblock,delete',
        ]);
        $tags = Tag::whereIn('id', $data['ids']);

        match ($data['action']) {
            'feature'   => $tags->update(['is_featured' => true]),
            'unfeature' => $tags->update(['is_featured' => false]),
            'auto'      => $tags->update(['auto_follow' => true]),
            'unauto'    => $tags->update(['auto_follow' => false]),
            'block'     => $tags->update(['is_blocked' => true, 'is_featured' => false, 'auto_follow' => false]),
            'unblock'   => $tags->update(['is_blocked' => false]),
            'delete'    => $tags->delete(),
        };
        if ($data['action'] === 'block') DB::table('tag_follows')->whereIn('tag_id', $data['ids'])->delete();

        return back()->with('success', 'Done.');
    }

    public function settings()
    {
        $this->allow(['admin']);

        return view('admin.hashtags.settings', ['s' => $this->hashtags->settings()]);
    }

    public function saveSettings(Request $request)
    {
        $this->allow(['admin']);
        $data = $request->validate([
            'limit' => 'required|integer|min:1|max:500', 'welcome' => 'required|in:off,new,all',
            'default' => 'required|in:off,daily,weekly',
            'discover' => 'nullable|array', 'discover.*' => 'in:featured,trending,followed,yours',
        ]);
        foreach (['replace_tag_page', 'card', 'summary', 'daily', 'weekly', 'email'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['limit'] = (int) $data['limit'];
        $data['discover'] = $data['discover'] ?? [];
        $this->hashtags->saveSettings($data);

        return back()->with('success', 'Settings saved.');
    }
}
