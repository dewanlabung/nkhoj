<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Blog\Models\Post;
use App\Domains\Blog\Models\TopicActivityLog;
use App\Domains\Blog\Models\TopicRule;
use App\Services\Topics as TopicsService;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TopicAdminController extends BaseAdminController
{
    use SavesOptimizedThumbnail;

    public const POST_TYPES = [
        'article'            => 'Articles',
        'sorted_list'        => 'Sorted Lists',
        'poll'               => 'Polls',
        'recipe'             => 'Recipes',
        'trivia_quiz'        => 'Trivia Quizzes',
        'personality_quiz'   => 'Personality Quizzes',
        'table_of_contents'  => 'Table of Contents',
        'event'              => 'Events',
        'reel'               => 'Reels',
    ];

    public function __construct(private TopicsService $topics) {}

    // ── Topics ───────────────────────────────────────────────────

    public function index(Request $request)
    {
        $this->requireAdmin();
        $q = trim((string) $request->query('search'));
        $perPage = (int) ($request->query('show') ?: 10);

        $roots = Topic::roots()
            ->withCount(['posts', 'followers'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name_en', 'like', "%{$q}%")
                ->orWhere('name_ne', 'like', "%{$q}%")))
            ->orderBy('sort_order')
            ->paginate($perPage)
            ->withQueryString();

        $roots->getCollection()->load(['children' => fn ($query) => $query
            ->withCount(['posts', 'followers'])->orderBy('sort_order')]);

        $stats = [
            'Topics'            => Topic::count(),
            'Posts With a Topic' => Post::whereNotNull('category_id')->count(),
            'No Topic'          => Post::withoutTopic()->count(),
            'Followers'         => DB::table('topic_follows')->distinct()->count('user_id'),
        ];

        return view('admin.topics.index', ['topics' => $roots, 'stats' => $stats, 'q' => $q, 'perPage' => $perPage]);
    }

    public function create()
    {
        $this->requireAdmin();
        return view('admin.topics.create', ['topic' => new Topic(), 'parents' => Topic::roots()->orderBy('sort_order')->get()]);
    }

    public function store(Request $request)
    {
        $this->requireAdmin();
        [$data, $cover] = $this->validateTopic($request);
        $data['slug'] = $data['slug'] ?: Str::slug($data['name_en']);
        if ($cover) $data['cover_image'] = $cover;

        Topic::create($data);
        Topic::forgetMenu();

        return redirect('/admin/topics')->with('success', 'Topic created.');
    }

    public function edit(int $id)
    {
        $this->requireAdmin();
        $topic = Topic::findOrFail($id);
        $parents = Topic::roots()->where('id', '!=', $id)->orderBy('sort_order')->get();

        return view('admin.topics.create', compact('topic', 'parents'));
    }

    public function update(Request $request, int $id)
    {
        $this->requireAdmin();
        $topic = Topic::findOrFail($id);
        [$data, $cover] = $this->validateTopic($request, $id);
        $data['slug'] = $data['slug'] ?: Str::slug($data['name_en']);
        if ($cover) $data['cover_image'] = $cover;

        $topic->update($data);

        return redirect('/admin/topics')->with('success', 'Topic updated.');
    }

    public function destroy(int $id)
    {
        $this->requireAdmin();
        Topic::findOrFail($id)->delete();

        return back()->with('success', 'Topic deleted. Its posts moved to No Topic.');
    }

    public function toggle(int $id)
    {
        $this->requireAdmin();
        $topic = Topic::findOrFail($id);
        $topic->update(['is_active' => !$topic->is_active]);

        return back()->with('success', $topic->is_active ? 'Topic enabled.' : 'Topic disabled.');
    }

    public function reorder(Request $request)
    {
        $this->requireAdmin();
        foreach ($request->input('order', []) as $index => $id) {
            Topic::where('id', $id)->update(['sort_order' => $index + 1]);
        }
        Topic::forgetMenu();

        return response()->json(['ok' => true]);
    }

    private function validateTopic(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name_en'      => 'required|string|max:100',
            'name_ne'      => 'nullable|string|max:100',
            'slug'         => 'nullable|string|max:100|unique:categories,slug' . ($ignoreId ? ",{$ignoreId}" : ''),
            'description'  => 'nullable|string|max:1000',
            'parent_id'    => 'nullable|exists:categories,id',
            'sort_order'   => 'nullable|integer',
            'color'        => 'nullable|string|max:20',
            'icon'         => 'nullable|string|max:20',
            'cover_image_file' => 'nullable|image|max:4096',
            'who_can_post' => 'required|in:' . implode(',', array_keys(Topic::WHO_CAN_POST)),
            'allowed_post_types'   => 'nullable|array',
            'allowed_post_types.*' => 'in:' . implode(',', array_keys(self::POST_TYPES)),
        ]);

        $cover = null;
        if ($request->hasFile('cover_image_file')) {
            $cover = $this->saveOptimizedThumbnail($request->file('cover_image_file'), 'topics');
        }
        unset($data['cover_image_file']);

        $data['is_active']            = $request->boolean('is_active');
        $data['is_featured']          = $request->boolean('is_featured');
        $data['posts_need_approval']  = $request->boolean('posts_need_approval');
        $data['allowed_post_types']   = $data['allowed_post_types'] ?? [];

        return [$data, $cover];
    }

    // ── No Topic ─────────────────────────────────────────────────

    public function noTopic(Request $request)
    {
        $this->requireAdmin();

        return view('admin.topics.no-topic', [
            'posts'  => Post::withoutTopic()->with('author')->latest()->paginate(10)->withQueryString(),
            'topics' => Topic::enabled()->orderBy('sort_order')->get(),
        ]);
    }

    public function moveNoTopic(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'ids'   => 'required|array', 'ids.*' => 'integer',
            'category_id' => 'required|exists:categories,id',
        ]);

        Post::whereIn('id', $data['ids'])->get()->each(
            fn (Post $post) => $this->topics->moveToTopic($post, (int) $data['category_id'], 'bulk_move', auth()->user())
        );

        return back()->with('success', count($data['ids']) . ' post(s) moved.');
    }

    // ── Rules ────────────────────────────────────────────────────

    public function rules(Request $request)
    {
        $this->requireAdmin();

        return view('admin.topics.rules', [
            'topics' => Topic::enabled()->orderBy('sort_order')->get(),
            'rules'  => TopicRule::with('topic')
                ->when(trim((string) $request->query('search')), fn ($q, $term) => $q->where('value', 'like', "%{$term}%"))
                ->orderBy('id')->paginate((int) ($request->query('show') ?: 10))->withQueryString(),
        ]);
    }

    public function storeRules(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'type'        => 'required|in:word,hashtag',
            'value'       => 'required|string|max:500',
            'category_id' => 'required|exists:categories,id',
        ]);

        $values = array_filter(array_unique(array_map(
            fn ($v) => ltrim(trim($v), '#'),
            explode(',', $data['value'])
        )));

        foreach ($values as $value) {
            TopicRule::updateOrCreate(
                ['type' => $data['type'], 'value' => mb_strtolower($value)],
                ['category_id' => $data['category_id']]
            );
        }

        return back()->with('success', count($values) . ' rule(s) saved.');
    }

    public function destroyRule(int $id)
    {
        $this->requireAdmin();
        TopicRule::findOrFail($id)->delete();

        return back()->with('success', 'Rule deleted.');
    }

    public function bulkRules(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer', 'action' => 'required|in:delete']);
        TopicRule::whereIn('id', $data['ids'])->delete();

        return back()->with('success', 'Rules deleted.');
    }

    // ── Activity ─────────────────────────────────────────────────

    public function activity(Request $request)
    {
        $this->requireAdmin();
        $filter = $request->query('filter');
        $map = ['authors' => 'composer', 'staff' => 'manual', 'rules' => 'rule', 'bulk' => 'bulk_move'];

        $logs = TopicActivityLog::with(['post', 'previousTopic', 'newTopic', 'causer'])
            ->when(isset($map[$filter]), fn ($q) => $q->where('source', $map[$filter]))
            ->latest('id')
            ->paginate((int) ($request->query('show') ?: 10))
            ->withQueryString();

        return view('admin.topics.activity', compact('logs', 'filter'));
    }

    // ── Settings ─────────────────────────────────────────────────

    public function settings()
    {
        $this->requireAdmin();
        return view('admin.topics.settings', ['s' => $this->topics->settings()]);
    }

    public function saveSettings(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'timeline_requirement' => 'required|in:required,optional,off',
            'author_can_change'    => 'required|in:not_allowed,while_editable,always',
            'posts_per_step'       => 'required|integer|min:10|max:5000',
            'skip_post_types'          => 'nullable|array',
            'skip_post_types.*'        => 'in:' . implode(',', array_keys(self::POST_TYPES)),
        ]);

        foreach (['strict_mode', 'file_new_posts', 'file_old_posts', 'show_topic_on_posts', 'show_topic_bar', 'only_my_topics', 'mute_topics'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['skip_post_types'] = $data['skip_post_types'] ?? [];

        $this->topics->saveSettings($data);

        return back()->with('success', 'Settings saved.');
    }

    public function howItWorks()
    {
        $this->requireAdmin();

        return view('admin.topics.how-it-works', [
            'stats' => [
                'topics'  => Topic::count(),
                'rules'   => TopicRule::count(),
                'noTopic' => Post::withoutTopic()->count(),
            ],
            's' => $this->topics->settings(),
        ]);
    }
}
