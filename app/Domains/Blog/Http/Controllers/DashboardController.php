<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Domains\Blog\Models\TopicActivityLog;
use App\Domains\Blog\Models\RecipeCategory;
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
        $validFormats = ['article','sorted_list','table_of_contents','trivia_quiz','personality_quiz','poll','recipe','event'];
        if (!in_array($postFormat, $validFormats)) $postFormat = 'article';

        if ($postFormat === 'event') {
            return view('dashboard.create-event', compact('categories', 'allTags'));
        }
        if ($postFormat === 'recipe') {
            $recipeCategories = RecipeCategory::active()->get();
            return view('dashboard.create-recipe', compact('categories', 'allTags', 'recipeCategories'));
        }
        if ($postFormat === 'poll') {
            return view('dashboard.create-poll', compact('categories', 'allTags'));
        }
        return view('dashboard.create', compact('categories', 'allTags', 'postFormat', 'topicRequirement'));
    }

    public function store(Request $request)
    {
        $isEvent  = $request->input('post_format') === 'event';
        $isRecipe = $request->input('post_format') === 'recipe';

        $rules = [
            'title'         => 'required|string|max:300',
            'excerpt'       => 'nullable|string|max:1000',
            'body'          => 'nullable|string',
            'category_id'   => $this->topicRequirementRule($request->input('post_format')) . '|exists:categories,id',
            'status'        => 'in:draft,published',
            'post_format'   => 'nullable|string|max:50',
            'seo_title'     => 'nullable|string|max:160',
            'seo_desc'      => 'nullable|string|max:320',
            'seo_keywords'  => 'nullable|string|max:300',
            'thumbnail_url'    => 'nullable|string|max:500',
            'thumbnail'        => 'nullable|image|max:4096',
            'tags'             => 'nullable|string',
            'sources'          => 'nullable|array',
            'sources.*.label'  => 'nullable|string|max:200',
            'sources.*.url'    => 'nullable|string|max:500',
            'article_faq_q'   => 'nullable|array',
            'article_faq_a'   => 'nullable|array',
        ];

        if ($isEvent) {
            $rules = array_merge($rules, [
                'event_start_at'          => 'nullable|date',
                'event_end_at'            => 'nullable|date',
                'event_organizer'         => 'nullable|string|max:200',
                'event_venue'             => 'nullable|string|max:200',
                'event_address'           => 'nullable|string',
                'event_lat'               => 'nullable|numeric',
                'event_lng'               => 'nullable|numeric',
                'event_registration_type' => 'nullable|string|max:50',
                'event_schedule'          => 'nullable|array',
                'event_schedule.*'        => 'nullable|string',
                'event_highlights'        => 'nullable|array',
                'event_highlights.*'      => 'nullable|string',
                'event_speakers'          => 'nullable|array',
                'event_speakers.*'        => 'nullable|string',
                'event_faq_q'             => 'nullable|array',
                'event_faq_a'             => 'nullable|array',
            ]);
        }

        if ($isRecipe) {
            $rules = array_merge($rules, [
                'recipe_difficulty'        => 'nullable|in:easy,medium,hard',
                'recipe_cuisine_type'      => 'nullable|string|max:100',
                'recipe_meal_type'         => 'nullable|in:breakfast,lunch,dinner,snack,dessert,beverage',
                'recipe_prep_time'         => 'nullable|string|max:50',
                'recipe_cook_time'         => 'nullable|string|max:50',
                'recipe_servings'          => 'nullable|string|max:50',
                'recipe_ingredients'       => 'nullable|array|max:100',
                'recipe_ingredients.*.amount' => 'nullable|string|max:100',
                'recipe_ingredients.*.item'   => 'nullable|string|max:300',
                'recipe_notes'             => 'nullable|string|max:2000',
            ]);
        }

        $data = $request->validate($rules);

        if (!empty($data['category_id'])) {
            $this->guardTopicChoice((int) $data['category_id'], $data['post_format'] ?? null);
        }

        $thumbnailUrl = $data['thumbnail_url'] ?? null;
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'posts');
        }

        $slug = Str::slug($data['title']);
        $base = $slug ?: 'post';
        $i = 1;
        while (Post::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}"; $i++;
        }

        $bodyBlocks = $this->textToBlocks($data['body'] ?? '');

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
            'category_id'   => $data['category_id'],
            'slug'          => $slug,
            'title'         => $data['title'],
            'excerpt'       => $data['excerpt'] ?? null,
            'body'          => $bodyBlocks,
            'status'        => $data['status'] ?? 'draft',
            'post_format'   => $data['post_format'] ?? 'article',
            'seo_title'     => $data['seo_title'] ?? null,
            'seo_desc'      => $data['seo_desc'] ?? null,
            'thumbnail_url' => $thumbnailUrl,
            'published_at'  => (($data['status'] ?? 'draft') === 'published') ? now() : null,
            'sources'       => $sources ?: null,
            'article_faq'   => $articleFaq ?: null,
        ];

        if ($isEvent) {
            // Build FAQ array from parallel q/a arrays
            $faqQ = $request->input('event_faq_q', []);
            $faqA = $request->input('event_faq_a', []);
            $faq  = [];
            foreach ($faqQ as $i => $q) {
                if (trim($q)) $faq[] = ['q' => $q, 'a' => $faqA[$i] ?? ''];
            }

            $postData = array_merge($postData, [
                'event_start_at'          => $data['event_start_at'] ?? null,
                'event_end_at'            => $data['event_end_at'] ?? null,
                'event_organizer'         => $data['event_organizer'] ?? null,
                'event_venue'             => $data['event_venue'] ?? null,
                'event_address'           => $data['event_address'] ?? null,
                'event_lat'               => $data['event_lat'] ?? null,
                'event_lng'               => $data['event_lng'] ?? null,
                'event_registration_type' => $data['event_registration_type'] ?? 'none',
                'event_schedule'          => array_filter($request->input('event_schedule', []), 'trim'),
                'event_highlights'        => array_filter($request->input('event_highlights', []), 'trim'),
                'event_speakers'          => array_filter($request->input('event_speakers', []), 'trim'),
                'event_faq'               => $faq ?: null,
            ]);
        }

        if ($isRecipe) {
            $ingredients = array_values(array_filter(
                $data['recipe_ingredients'] ?? [],
                fn ($ing) => !empty($ing['amount']) || !empty($ing['item'])
            ));

            $postData = array_merge($postData, [
                'recipe_difficulty'   => $data['recipe_difficulty'] ?? null,
                'recipe_cuisine_type' => $data['recipe_cuisine_type'] ?? null,
                'recipe_meal_type'    => $data['recipe_meal_type'] ?? null,
                'recipe_prep_time'    => $data['recipe_prep_time'] ?? null,
                'recipe_cook_time'    => $data['recipe_cook_time'] ?? null,
                'recipe_servings'     => $data['recipe_servings'] ?? null,
                'recipe_ingredients'  => $ingredients ?: null,
                'recipe_notes'        => $data['recipe_notes'] ?? null,
            ]);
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

        $label = $isEvent ? 'Event' : ($isRecipe ? 'Recipe' : 'Article');
        return redirect('/dashboard')->with('success', "{$label} saved!");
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

        if ($post->post_format === 'recipe') {
            $recipeCategories = RecipeCategory::active()->get();
            return view('dashboard.edit-recipe', compact('post', 'categories', 'bodyText', 'allTags', 'currentTags', 'recipeCategories'));
        }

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
            'scheduled_at'   => 'nullable|date',
            'seo_title'      => 'nullable|string|max:160',
            'seo_desc'       => 'nullable|string|max:320',
            'thumbnail_url'  => 'nullable|string|max:500',
            'thumbnail'      => 'nullable|image|max:4096',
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
            'recipe_difficulty'        => 'nullable|in:easy,medium,hard',
            'recipe_cuisine_type'      => 'nullable|string|max:100',
            'recipe_meal_type'         => 'nullable|in:breakfast,lunch,dinner,snack,dessert,beverage',
            'recipe_prep_time'         => 'nullable|string|max:50',
            'recipe_cook_time'         => 'nullable|string|max:50',
            'recipe_servings'          => 'nullable|string|max:50',
            'recipe_ingredients'       => 'nullable|array|max:100',
            'recipe_ingredients.*.amount' => 'nullable|string|max:100',
            'recipe_ingredients.*.item'   => 'nullable|string|max:300',
            'recipe_notes'             => 'nullable|string|max:2000',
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

        $thumbnailUrl = $data['thumbnail_url'] ?? $post->thumbnail_url;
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

        $post->update([
            'slug'           => $slug,
            'category_id'    => $data['category_id'],
            'title'          => $data['title'],
            'excerpt'        => $data['excerpt'] ?? null,
            'body'           => $this->textToBlocks($data['body'] ?? ''),
            'status'         => $data['status'],
            'visibility'     => $data['visibility'] ?? 'public',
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
        ] + ($post->post_format === 'recipe' ? [
            'recipe_difficulty'   => $data['recipe_difficulty'] ?? null,
            'recipe_cuisine_type' => $data['recipe_cuisine_type'] ?? null,
            'recipe_meal_type'    => $data['recipe_meal_type'] ?? null,
            'recipe_prep_time'    => $data['recipe_prep_time'] ?? null,
            'recipe_cook_time'    => $data['recipe_cook_time'] ?? null,
            'recipe_servings'     => $data['recipe_servings'] ?? null,
            'recipe_ingredients'  => array_values(array_filter(
                $data['recipe_ingredients'] ?? [],
                fn ($ing) => !empty($ing['amount']) || !empty($ing['item'])
            )) ?: null,
            'recipe_notes'        => $data['recipe_notes'] ?? null,
        ] : []));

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

        return redirect('/dashboard')->with('success', 'Article updated!');
    }

    public function destroy(int $id)
    {
        $post = $this->editablePostQuery($id)->firstOrFail();
        $post->delete();

        return redirect('/dashboard')->with('success', 'Deleted.');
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
}
