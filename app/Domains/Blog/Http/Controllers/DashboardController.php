<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Domains\Blog\Models\TopicActivityLog;
use App\Jobs\CreateNotification;
use App\Models\Blog\Category;
use App\Models\Blog\Comment;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\MediaContent\Story;
use App\Services\Topics as TopicsService;
use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Traits\SavesOptimizedThumbnail;

class DashboardController extends Controller
{
    use \App\Domains\Blog\Concerns\SavesPostContent;

    use SavesOptimizedThumbnail;

    public function __construct(private TopicsService $topics, private SpamGuardService $spamGuard) {}

    /** Required unless the topic requirement is optional/off, or this post type is exempt. */
    private function topicRequirementRule(?string $postFormat): string
    {
        $settings = $this->topics->settings();
        if ($postFormat && in_array($postFormat, $settings['skip_post_types'] ?? [], true)) {
            return 'nullable';
        }

        return $settings['timeline_requirement'] === 'required' ? 'required' : 'nullable';
    }
    public function index()
    {
        $posts = Post::where('author_id', auth()->id())->latest()->paginate(20);
        $stats = [
            'total'     => Post::where('author_id', auth()->id())->count(),
            'published' => Post::where('author_id', auth()->id())->where('status', 'published')->count(),
            'drafts'    => Post::where('author_id', auth()->id())->where('status', 'draft')->count(),
            'views'     => Post::where('author_id', auth()->id())->sum('view_count'),
        ];
        return view('dashboard.index', compact('posts', 'stats'));
    }

    public function analytics()
    {
        $userId = auth()->id();

        $totalViews = Post::where('author_id', $userId)->sum('view_count');
        $totalPosts = Post::where('author_id', $userId)->where('status', 'published')->count();

        $topPosts = Post::where('author_id', $userId)
            ->where('status', 'published')
            ->orderByDesc('view_count')
            ->limit(10)
            ->get(['id', 'title', 'slug', 'view_count', 'published_at']);

        // Views by month (last 6 months)
        $viewsByMonth = Post::where('author_id', $userId)
            ->where('status', 'published')
            ->where('published_at', '>=', now()->subMonths(6))
            ->select(
                DB::raw('DATE_FORMAT(published_at, "%Y-%m") as month'),
                DB::raw('SUM(view_count) as views'),
                DB::raw('COUNT(*) as posts')
            )
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $commentCount = 0;
        try {
            $commentCount = Comment::whereIn('post_id',
                Post::where('author_id', $userId)->pluck('id')
            )->count();
        } catch (\Throwable) {}

        $scheduled = Post::where('author_id', $userId)->where('status', 'scheduled')->count();
        $drafts    = Post::where('author_id', $userId)->where('status', 'draft')->count();

        return view('dashboard.analytics', compact(
            'totalViews', 'totalPosts', 'topPosts',
            'viewsByMonth', 'commentCount', 'scheduled', 'drafts'
        ));
    }

    public function create()
    {
        $categories  = Category::roots()->enabled()->orderBy('sort_order')->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get()
            ->filter(fn (Category $c) => $c->canBePostedToBy(auth()->user()));
        $allTags     = Tag::orderBy('name_en')->get();
        $topicRequirement = $this->topics->settings()['timeline_requirement'];
        $postFormat  = request('format', 'article');
        $validFormats = ['article','sorted_list','table_of_contents','trivia_quiz','personality_quiz','poll'];
        if (!in_array($postFormat, $validFormats)) $postFormat = 'article';
        if (!\App\Support\PostFormats::on($postFormat)) {
            return redirect('/posts/create?format=article')->with('error', 'This kind of post is turned off.');
        }

        $samaj = null;
        if (request()->filled('samaj')) {
            $samaj = \App\Domains\Samaj\Models\Samaj::where('slug', request('samaj'))->first();
            if ($samaj && (!$samaj->module_articles || !$samaj->canPost(auth()->user()))) {
                $samaj = null;
            }
        }

        if ($postFormat === 'poll') {
            return view('dashboard.create-poll', compact('categories', 'allTags'));
        }
        return view('dashboard.create', compact('categories', 'allTags', 'postFormat', 'topicRequirement', 'samaj'));
    }

    public function store(Request $request)
    {
        $rules = [
            'title'         => 'required|string|max:300',
            'excerpt'       => 'nullable|string|max:1000',
            'body'          => 'nullable|string',
            'category_id'   => $this->topicRequirementRule($request->input('post_format')) . '|exists:categories,id',
            'status'        => 'in:draft,published',
            'audience'      => ['nullable', \Illuminate\Validation\Rule::in(\App\Core\Services\AudienceVisibility::OPTIONS)],
            'post_format'   => 'nullable|string|max:50',
            'seo_title'     => 'nullable|string|max:160',
            'seo_desc'      => 'nullable|string|max:320',
            'seo_keywords'  => 'nullable|string|max:300',
            'thumbnail_url'    => 'nullable|string|max:500',
            'thumbnail'        => 'nullable|image|max:' . (\App\Services\SiteOption::limit('max_image_size', 4, 20) * 1024),
            'tags'             => 'nullable|string',
            'sources'          => 'nullable|array',
            'sources.*.label'  => 'nullable|string|max:200',
            'sources.*.url'    => 'nullable|string|max:500',
            'article_faq_q'   => 'nullable|array',
            'article_faq_a'   => 'nullable|array',
            'samaj_id'         => 'nullable|exists:samajs,id',
        ];

        $data = $request->validate($rules);

        if (!empty($data['category_id'])) {
            $this->guardTopicChoice((int) $data['category_id'], $data['post_format'] ?? null);
        }

        // A samaj_id is only honored when the Samaj actually allows Articles and the author is
        // an approved member — never trust the hidden field alone.
        $samaj = null;
        if (!empty($data['samaj_id'])) {
            $samaj = \App\Domains\Samaj\Models\Samaj::find($data['samaj_id']);
            abort_if($samaj && (!$samaj->module_articles || !$samaj->canPost(auth()->user())), 403, 'You must be an approved member to write an article in this Samaj.');
        }

        $format = $data['post_format'] ?? 'article';
        if (!\App\Support\PostFormats::on($format)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['post_format' => 'This kind of post is turned off.']);
        }

        $thumbnailUrl = $this->savedImageAddress($data['thumbnail_url'] ?? null);
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'posts');
        }

        $slug = Str::slug($data['title']);
        $base = $slug ?: 'post';
        $i = 1;
        while (Post::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}"; $i++;
        }

        $bodyBlocks = $this->textToBlocks($data['body'] ?? '', auth()->user()->isEditor());

        $faqQ = $request->input('article_faq_q', []);
        $faqA = $request->input('article_faq_a', []);
        $articleFaq = [];
        foreach ($faqQ as $idx => $q) {
            if (trim($q)) $articleFaq[] = ['q' => $q, 'a' => $faqA[$idx] ?? ''];
        }

        $sources = array_values(array_filter($request->input('sources', []), fn($s) => !empty($s['label']) || !empty($s['url'])));

        $postData = [
            'uuid'          => Str::uuid(),
            'author_id'     => auth()->id(),
            'samaj_id'      => $samaj?->id,
            'category_id'   => $data['category_id'],
            'slug'          => $slug,
            'title'         => $data['title'],
            'excerpt'       => $data['excerpt'] ?? null,
            'body'          => $bodyBlocks,
            'status'        => $data['status'] ?? 'draft',
            'audience'      => $data['audience'] ?? 'public',
            'post_format'   => $data['post_format'] ?? 'article',
            'seo_title'     => $data['seo_title'] ?? null,
            'seo_desc'      => $data['seo_desc'] ?? null,
            'thumbnail_url' => $thumbnailUrl,
            'published_at'  => (($data['status'] ?? 'draft') === 'published') ? now() : null,
            'sources'       => $sources ?: null,
            'article_faq'   => $articleFaq ?: null,
        ];

        $held = \App\Services\PostApproval::mustHold(auth()->user(), $postData['status']);
        if ($held) {
            $postData['status'] = 'draft';
            $postData['published_at'] = null;
        }

        $post = Post::create($postData);
        $this->syncTags($post, $data['tags'] ?? '');

        if ($post->category_id) {
            TopicActivityLog::record($post->id, null, $post->category_id, 'composer', auth()->id());
        } elseif ($this->topics->settings()['file_new_posts']) {
            $this->topics->fileByRules($post);
        }

        if ($post->status === 'published') {
            $this->notifyFollowersOfNewPost($post);
            $this->spamGuard->checkPost($post);
        }

        // Create a story from this post if toggled on
        if ($request->boolean('add_to_stories') && $post->status === 'published') {
            Story::create([
                'user_id'    => auth()->id(),
                'post_id'    => $post->id,
                'media_url'  => $post->thumbnail_url ?? '',
                'media_type' => 'image',
                'caption'    => $post->title,
                'expires_at' => now()->addHours(24),
            ]);
        }

        if ($samaj) {
            return redirect("/samaj/{$samaj->slug}")->with('success', $held ? 'Saved. It will appear after approval.' : 'Article saved!');
        }

        return redirect('/posts/mine')->with('success', $held ? 'Saved. It will appear after approval.' : 'Article saved!');
    }

    /** Owners manage their own posts; admins may manage any post. */
    private function editablePostQuery(int $id): \Illuminate\Database\Eloquent\Builder
    {
        $query = Post::where('id', $id);
        if (!auth()->user()->isAdmin()) {
            $query->where('author_id', auth()->id());
        }
        return $query;
    }

    public function edit(int $id)
    {
        $post       = $this->editablePostQuery($id)->with('tags')->firstOrFail();
        $categories = Category::enabled()->orderBy('sort_order')->get()
            ->filter(fn (Category $c) => $c->id === $post->category_id || $c->canBePostedToBy(auth()->user()));
        $allTags    = Tag::orderBy('name_en')->get();
        $canChangeTopic = $this->authorCanChangeTopic($post);
        $topicRequirement = $this->topics->settings()['timeline_requirement'];

        $bodyText = is_array($post->body)
            ? implode("\n\n", array_column($post->body, 'content'))
            : ($post->body ?? '');

        $currentTags = $post->tags->pluck('name_en')->implode(', ');

        return view('dashboard.edit', compact('post', 'categories', 'bodyText', 'allTags', 'currentTags', 'canChangeTopic', 'topicRequirement'));
    }

    public function update(Request $request, int $id)
    {
        $post = $this->editablePostQuery($id)->firstOrFail();

        $data = $request->validate([
            'title'          => 'required|string|max:300',
            'slug'           => 'nullable|string|max:300',
            'excerpt'        => 'nullable|string|max:500',
            'body'           => 'nullable|string',
            'category_id'   => 'nullable|exists:categories,id',
            'status'         => 'in:draft,published,scheduled,archived',
            'visibility'     => 'nullable|in:public,members,private',
            'audience'       => ['nullable', \Illuminate\Validation\Rule::in(\App\Core\Services\AudienceVisibility::OPTIONS)],
            'scheduled_at'   => 'nullable|date',
            'seo_title'      => 'nullable|string|max:160',
            'seo_desc'       => 'nullable|string|max:320',
            'thumbnail_url'  => 'nullable|string|max:500',
            'thumbnail'      => 'nullable|image|max:' . (\App\Services\SiteOption::limit('max_image_size', 4, 20) * 1024),
            'image_caption'  => 'nullable|string|max:300',
            'tags'           => 'nullable|string',
            'is_featured'    => 'nullable|boolean',
            'is_breaking'    => 'nullable|boolean',
            'is_slider'      => 'nullable|boolean',
            'is_recommended' => 'nullable|boolean',
            'is_pro'         => 'nullable|boolean',
            'article_faq_q'    => 'nullable|array',
            'article_faq_a'    => 'nullable|array',
            'sources'          => 'nullable|array',
            'sources.*.label'  => 'nullable|string|max:200',
            'sources.*.url'    => 'nullable|string|max:500',
        ]);

        $previousTopicId = $post->category_id;
        $newTopicId = (int) ($data['category_id'] ?? 0) ?: null;
        if ($newTopicId !== $previousTopicId) {
            if (!$this->authorCanChangeTopic($post)) {
                $newTopicId = $previousTopicId;
            } elseif ($newTopicId) {
                $this->guardTopicChoice($newTopicId, $post->post_format);
            }
        }
        $data['category_id'] = $newTopicId;

        $thumbnailUrl = str_starts_with((string) ($data['thumbnail_url'] ?? ''), 'blob:')
            ? $post->thumbnail_url
            : ($data['thumbnail_url'] ?? $post->thumbnail_url);
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'posts');
        }

        $faqQ = $request->input('article_faq_q', []);
        $faqA = $request->input('article_faq_a', []);
        $articleFaq = [];
        foreach ($faqQ as $i => $q) {
            if (trim($q)) $articleFaq[] = ['q' => $q, 'a' => $faqA[$i] ?? ''];
        }

        $sources = array_values(array_filter($request->input('sources', []), fn($s) => !empty($s['label']) || !empty($s['url'])));

        $slug = $data['slug'] ?? $post->slug;
        if ($slug !== $post->slug) {
            $slug = Str::slug($slug) ?: $post->slug;
            $base = $slug; $i = 1;
            while (Post::where('slug', $slug)->where('id', '!=', $post->id)->exists()) {
                $slug = "{$base}-{$i}"; $i++;
            }
        }

        $held = \App\Services\PostApproval::mustHold(auth()->user(), $data['status'] ?? $post->status, $post);
        if ($held) {
            $data['status'] = 'draft';
            $data['scheduled_at'] = null;
        }
        $data['status'] ??= $post->status;

        $post->update([
            'slug'           => $slug,
            'category_id'    => $data['category_id'],
            'title'          => $data['title'],
            'excerpt'        => $data['excerpt'] ?? null,
            'body'           => $this->textToBlocks($data['body'] ?? '', auth()->user()->isEditor()),
            'status'         => $data['status'],
            'visibility'     => $data['visibility'] ?? 'public',
            'audience'       => $data['audience'] ?? $post->audience,
            'scheduled_at'   => $data['scheduled_at'] ?? null,
            'seo_title'      => $data['seo_title'] ?? null,
            'seo_desc'       => $data['seo_desc'] ?? null,
            'thumbnail_url'  => $thumbnailUrl,
            'image_caption'  => $data['image_caption'] ?? null,
            'is_featured'    => (bool) ($request->input('is_featured', 0)),
            'is_breaking'    => (bool) ($request->input('is_breaking', 0)),
            'is_slider'      => (bool) ($request->input('is_slider', 0)),
            'is_recommended' => (bool) ($request->input('is_recommended', 0)),
            'is_pro'         => (bool) ($request->input('is_pro', 0)),
            'article_faq'    => $articleFaq ?: null,
            'sources'        => $sources ?: null,
            'published_at'   => ($data['status'] === 'published' && !$post->published_at) ? now() : $post->published_at,
        ]);

        $this->syncTags($post, $data['tags'] ?? '');

        if ($post->wasChanged('category_id')) {
            TopicActivityLog::record($post->id, $previousTopicId, $post->category_id, 'composer', auth()->id());
        } elseif (!$post->category_id && $this->topics->settings()['file_new_posts']) {
            $this->topics->fileByRules($post);
        }

        if ($post->wasChanged('status') && $post->status === 'published') {
            $this->notifyFollowersOfNewPost($post);
            $this->spamGuard->checkPost($post);
        }

        // Create a story from this post if toggled on
        if ($request->boolean('add_to_stories') && $post->status === 'published') {
            Story::create([
                'user_id'    => auth()->id(),
                'post_id'    => $post->id,
                'media_url'  => $post->thumbnail_url ?? '',
                'media_type' => 'image',
                'caption'    => $post->title,
                'expires_at' => now()->addHours(24),
            ]);
        }

        return redirect('/posts/mine')->with('success', $held ? 'Saved. It will appear after approval.' : 'Article updated!');
    }

    public function destroy(int $id)
    {
        $post = $this->editablePostQuery($id)->firstOrFail();
        $post->delete();

        return redirect('/posts/mine')->with('success', 'Deleted.');
    }

    /** @throws \Illuminate\Validation\ValidationException */
    private function guardTopicChoice(int $topicId, ?string $postFormat): void
    {
        $topic = Category::find($topicId);
        if (!$topic || !$topic->is_active) {
            throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => 'Pick a topic that is open to new posts.']);
        }
        if (!$topic->canBePostedToBy(auth()->user())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => 'Only ' . lcfirst($topic->whoCanPostLabel()) . ' can post in ' . $topic->name_en . '.']);
        }
        if (!$topic->allowsPostType($postFormat)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => $topic->name_en . ' doesn\'t accept this kind of post.']);
        }
    }

    private function authorCanChangeTopic(Post $post): bool
    {
        if (auth()->user()->isMod()) return true;

        return match ($this->topics->settings()['author_can_change']) {
            'always'         => true,
            'while_editable' => $post->status !== 'published',
            default          => false,
        };
    }

    private function savedImageAddress(?string $url): ?string
    {
        return $url && !str_starts_with($url, 'blob:') ? $url : null;
    }
}
