<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Models\Configuration\AdZone;
use App\Models\QnA\Answer;
use App\Models\Blog\Comment;
use App\Models\Core\ContactMessage;
use App\Models\Core\NewsletterSubscriber;
use App\Models\Core\NewsletterTemplate;
use App\Domains\Blog\Models\Category as Topic;
use App\Models\MediaContent\Poll;
use App\Models\MediaContent\Story;
use App\Domains\Blog\Concerns\DeletesStoryMedia;
use App\Models\Blog\Post;
use App\Models\QnA\Question;
use App\Models\Blog\Tag;
use App\Domains\Recipes\Models\Recipe;
use App\Domains\Recipes\Models\RecipeCategory;
use App\Domains\Events\Models\Event;
use App\Domains\Events\Models\EventCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ContentController extends BaseAdminController
{
    use DeletesStoryMedia;

    // Categories/Topics admin moved to TopicAdminController (Admin > Topics).

    // ── Posts ──────────────────────────────────────────────────

    public function posts(Request $request)
    {
        $this->requireAdmin();
        $query = Post::with(['author', 'category']);
        if ($request->filled('status'))      $query->where('status', $request->status);
        if ($request->filled('post_format')) $query->where('post_format', $request->post_format);
        if ($request->filled('q'))           $query->where('title', 'like', '%' . $request->q . '%');
        if ($request->boolean('incomplete')) {
            $query->where(function ($q) {
                $q->whereNull('seo_title')->orWhere('seo_title', '')
                    ->orWhereNull('seo_desc')->orWhere('seo_desc', '')
                    ->orWhereNull('sources')->orWhere('sources', '[]')
                    ->orWhereNull('article_faq')->orWhere('article_faq', '[]');
            });
        }
        return view('admin.posts', [
            'posts'   => $query->latest()->paginate(20),
            'allTags' => Tag::orderBy('name_en')->get(['id', 'name_en']),
            'counts'  => [
                'all'       => Post::count(),
                'published' => Post::where('status', 'published')->count(),
                'draft'     => Post::where('status', 'draft')->count(),
                'scheduled' => Post::where('status', 'scheduled')->count(),
                'archived'  => Post::where('status', 'archived')->count(),
            ],
        ]);
    }

    public function updatePostStatus(Request $request, int $id)
    {
        $this->requireAdmin();
        $data = $request->validate(['status' => 'required|in:draft,published,scheduled,archived']);
        $post = Post::findOrFail($id);
        $post->update([
            'status'       => $data['status'],
            'published_at' => ($data['status'] === 'published' && !$post->published_at) ? now() : $post->published_at,
        ]);
        $this->flushPostCaches();
        return back()->with('success', 'Status updated.');
    }

    public function deletePost(int $id)
    {
        $this->requireAdmin();
        Post::findOrFail($id)->delete();
        $this->flushPostCaches();
        return back()->with('success', 'Post deleted.');
    }

    public function togglePostPro(int $id)
    {
        $this->requireAdmin();
        $post = Post::findOrFail($id);
        $post->update(['is_pro' => !$post->is_pro]);
        return back()->with('success', $post->is_pro ? 'Post marked as Pro.' : 'Pro restriction removed.');
    }

    // ── Events ─────────────────────────────────────────────────

    public function events(Request $request)
    {
        $this->requireAdmin();
        $query = Event::with('organizer');
        if ($request->filled('q')) $query->where('title', 'like', '%' . $request->q . '%');
        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));
        return view('admin.events', [
            'events' => $query->latest('starts_at')->paginate($perPage)->withQueryString(),
        ]);
    }

    public function bulkEventAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:publish,unpublish,feature,unfeature,delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);

        match ($data['action']) {
            'publish'   => Event::whereIn('id', $data['ids'])->update(['is_published' => true]),
            'unpublish' => Event::whereIn('id', $data['ids'])->update(['is_published' => false]),
            'feature'   => Event::whereIn('id', $data['ids'])->update(['is_featured' => true]),
            'unfeature' => Event::whereIn('id', $data['ids'])->update(['is_featured' => false]),
            'delete'    => Event::whereIn('id', $data['ids'])->delete(),
        };

        return back()->with('success', 'Bulk action applied.');
    }

    public function toggleEventPublished(int $id)
    {
        $this->requireAdmin();
        $event = Event::findOrFail($id);
        $event->update(['is_published' => !$event->is_published]);
        return back()->with('success', $event->is_published ? 'Event published.' : 'Event unpublished.');
    }

    public function toggleEventFeatured(int $id)
    {
        $this->requireAdmin();
        $event = Event::findOrFail($id);
        $event->update(['is_featured' => !$event->is_featured]);
        return back()->with('success', $event->is_featured ? 'Event featured.' : 'Event unfeatured.');
    }

    public function deleteEvent(int $id)
    {
        $this->requireAdmin();
        Event::findOrFail($id)->delete();
        return back()->with('success', 'Event deleted.');
    }

    public function bulkPostAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:publish,draft,archived,delete,tag',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
            'tag_id' => 'nullable|integer|exists:tags,id',
        ]);

        if ($data['action'] === 'delete') {
            Post::whereIn('id', $data['ids'])->delete();
        } elseif ($data['action'] === 'tag') {
            $request->validate(['tag_id' => 'required|integer|exists:tags,id']);
            Post::whereIn('id', $data['ids'])->get()
                ->each(fn($post) => $post->tags()->syncWithoutDetaching([$data['tag_id']]));
        } else {
            Post::whereIn('id', $data['ids'])->update(['status' => $data['action']]);
        }

        return back()->with('success', 'Bulk action applied.');
    }

    // ── Comments ───────────────────────────────────────────────

    public function comments(Request $request)
    {
        $this->requireAdmin();
        $query = Comment::with(['post', 'author']);
        if ($request->filled('q')) $query->where('body', 'like', '%' . $request->q . '%');
        return view('admin.comments', ['comments' => $query->latest()->paginate(30)]);
    }

    public function approveComment(int $id)
    {
        $this->requireAdmin();
        Comment::findOrFail($id)->update(['is_approved' => true]);
        return back()->with('success', 'Comment approved.');
    }

    public function deleteComment(int $id)
    {
        $this->requireAdmin();
        Comment::findOrFail($id)->delete();
        return back()->with('success', 'Comment deleted.');
    }

    // ── Tags ───────────────────────────────────────────────────

    public function tags(Request $request, \App\Services\TagAnalytics $analytics)
    {
        $this->requireAdmin();
        $uses = $analytics->totals();

        return view('admin.tags', [
            'tags' => Tag::orderByDesc('id')->get()->each(fn ($t) => $t->uses = (int) ($uses[$t->id] ?? 0)),
            'report' => $analytics->report($request->query('days') == 30 ? 30 : 7),
        ]);
    }

    public function storeTag(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['name_en' => 'required|string|max:100', 'name_ne' => 'nullable|string|max:100', 'slug' => 'nullable|string|max:100']);
        $data['slug'] = $data['slug'] ?: Str::slug($data['name_en']);
        Tag::firstOrCreate(['slug' => $data['slug']], $data);
        return back()->with('success', 'Tag created.');
    }

    public function updateTag(Request $request, int $id)
    {
        $this->requireAdmin();
        $data = $request->validate(['name_en' => 'required|string|max:100', 'name_ne' => 'nullable|string|max:100']);
        $error = \App\Services\Hashtags::rename(Tag::findOrFail($id), $data['name_en'], $data['name_ne'] ?? null);

        return back()->with($error ? 'error' : 'success', $error ?? 'Tag updated.');
    }

    public function deleteTag(int $id)
    {
        $this->requireAdmin();
        Tag::findOrFail($id)->delete();
        return back()->with('success', 'Tag deleted.');
    }

    public function bulkDeleteTags(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);
        $count = Tag::whereIn('id', $data['ids'])->delete();

        return back()->with('success', $count . ' ' . Str::plural('tag', $count) . ' deleted.');
    }

    // ── Recipe Categories ────────────────────────────────────────

    public function recipeCategories()
    {
        $this->requireAdmin();
        return view('admin.recipe-categories', [
            'categories' => RecipeCategory::orderBy('sort_order')->get(),
        ]);
    }

    public function storeRecipeCategory(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:recipe_categories,name',
            'icon' => 'nullable|string|max:10',
        ]);
        $max = RecipeCategory::max('sort_order') ?? 0;
        RecipeCategory::create([
            'name'       => $data['name'],
            'slug'       => Str::slug($data['name']),
            'icon'       => $data['icon'] ?? null,
            'sort_order' => $max + 1,
            'is_active'  => true,
        ]);
        return back()->with('success', 'Recipe category added.');
    }

    public function updateRecipeCategory(Request $request, int $id)
    {
        $this->requireAdmin();
        $category = RecipeCategory::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:recipe_categories,name,' . $category->id,
            'icon' => 'nullable|string|max:10',
        ]);
        $category->update([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'icon' => $data['icon'] ?? null,
        ]);
        return back()->with('success', 'Recipe category updated.');
    }

    public function toggleRecipeCategory(int $id)
    {
        $this->requireAdmin();
        $category = RecipeCategory::findOrFail($id);
        $category->update(['is_active' => !$category->is_active]);
        return back()->with('success', $category->is_active ? 'Recipe category enabled.' : 'Recipe category disabled.');
    }

    public function deleteRecipeCategory(int $id)
    {
        $this->requireAdmin();
        RecipeCategory::findOrFail($id)->delete();
        return back()->with('success', 'Recipe category deleted.');
    }

    // ── Recipes ────────────────────────────────────────────────

    public function recipes(Request $request)
    {
        $this->requireAdmin();
        $query = Recipe::with('user');
        if ($request->filled('q')) $query->where('title', 'like', '%' . $request->q . '%');
        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));
        return view('admin.recipes', [
            'recipes' => $query->latest()->paginate($perPage)->withQueryString(),
        ]);
    }

    public function bulkRecipeAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:publish,unpublish,feature,unfeature,delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);

        match ($data['action']) {
            'publish'   => Recipe::whereIn('id', $data['ids'])->update(['is_published' => true]),
            'unpublish' => Recipe::whereIn('id', $data['ids'])->update(['is_published' => false]),
            'feature'   => Recipe::whereIn('id', $data['ids'])->update(['is_featured' => true]),
            'unfeature' => Recipe::whereIn('id', $data['ids'])->update(['is_featured' => false]),
            'delete'    => Recipe::whereIn('id', $data['ids'])->delete(),
        };

        return back()->with('success', 'Bulk action applied.');
    }

    public function toggleRecipePublished(int $id)
    {
        $this->requireAdmin();
        $recipe = Recipe::findOrFail($id);
        $recipe->update(['is_published' => !$recipe->is_published]);
        return back()->with('success', $recipe->is_published ? 'Recipe published.' : 'Recipe unpublished.');
    }

    public function toggleRecipeFeatured(int $id)
    {
        $this->requireAdmin();
        $recipe = Recipe::findOrFail($id);
        $recipe->update(['is_featured' => !$recipe->is_featured]);
        return back()->with('success', $recipe->is_featured ? 'Recipe featured.' : 'Recipe unfeatured.');
    }

    public function deleteRecipe(int $id)
    {
        $this->requireAdmin();
        Recipe::findOrFail($id)->delete();
        return back()->with('success', 'Recipe deleted.');
    }

    // ── Samaj ──────────────────────────────────────────────────

    public function samaj(Request $request)
    {
        $this->requireAdmin();
        $query = \App\Domains\Samaj\Models\Samaj::with('creator');
        if ($request->filled('q')) $query->where('name', 'like', '%' . $request->q . '%');
        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));
        return view('admin.samaj', [
            'samajs' => $query->latest()->paginate($perPage)->withQueryString(),
            'stats' => [
                'total'   => \App\Domains\Samaj\Models\Samaj::count(),
                'public'  => \App\Domains\Samaj\Models\Samaj::where('privacy', 'public')->count(),
                'pending_posts' => \App\Domains\Samaj\Models\SamajPost::where('status', 'pending')->count(),
                'pending_timeline' => \App\Domains\Samaj\Models\SamajTimelineEntry::where('status', 'pending')->count(),
                'open_proposals' => \App\Domains\Samaj\Models\SamajProposal::where('status', 'open')->count(),
            ],
        ]);
    }

    public function bulkSamajAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:feature,unfeature,delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);

        match ($data['action']) {
            'feature'   => \App\Domains\Samaj\Models\Samaj::whereIn('id', $data['ids'])->update(['is_featured' => true]),
            'unfeature' => \App\Domains\Samaj\Models\Samaj::whereIn('id', $data['ids'])->update(['is_featured' => false]),
            'delete'    => \App\Domains\Samaj\Models\Samaj::whereIn('id', $data['ids'])->delete(),
        };

        return back()->with('success', 'Bulk action applied.');
    }

    public function toggleSamajFeatured(int $id)
    {
        $this->requireAdmin();
        $samaj = \App\Domains\Samaj\Models\Samaj::findOrFail($id);
        $samaj->update(['is_featured' => !$samaj->is_featured]);
        return back()->with('success', $samaj->is_featured ? 'Samaj featured.' : 'Samaj unfeatured.');
    }

    public function deleteSamaj(int $id)
    {
        $this->requireAdmin();
        \App\Domains\Samaj\Models\Samaj::findOrFail($id)->delete();
        return back()->with('success', 'Samaj deleted.');
    }

    /**
     * Site-wide defaults for brand-new Samaj (module toggles, daily post limit) — distinct
     * from the per-Samaj Settings page its own admin uses. Each Samaj can still override
     * every one of these for itself; this only sets what a new one starts with.
     */
    public function samajSettings()
    {
        $this->requireAdmin();
        $defaults = app(\App\Services\Samaj\SamajSettingsService::class)->defaults();
        return view('admin.samaj-settings', compact('defaults'));
    }

    public function updateSamajSettings(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'default_module_qna'                => 'nullable|boolean',
            'default_module_articles'           => 'nullable|boolean',
            'default_module_timeline'           => 'nullable|boolean',
            'default_module_proposals'          => 'nullable|boolean',
            'default_module_events'             => 'nullable|boolean',
            'default_module_aid'                => 'nullable|boolean',
            'default_module_resources'          => 'nullable|boolean',
            'default_module_chapters'           => 'nullable|boolean',
            'default_member_post_limit_per_day' => 'required|integer|min:0|max:1000',
        ]);

        app(\App\Services\Samaj\SamajSettingsService::class)->save([
            'default_module_qna'                => $request->boolean('default_module_qna'),
            'default_module_articles'           => $request->boolean('default_module_articles'),
            'default_module_timeline'           => $request->boolean('default_module_timeline'),
            'default_module_proposals'          => $request->boolean('default_module_proposals'),
            'default_module_events'             => $request->boolean('default_module_events'),
            'default_module_aid'                => $request->boolean('default_module_aid'),
            'default_module_resources'          => $request->boolean('default_module_resources'),
            'default_module_chapters'           => $request->boolean('default_module_chapters'),
            'default_member_post_limit_per_day' => $data['default_member_post_limit_per_day'],
        ]);

        return back()->with('success', 'Advanced Samaj settings saved. These apply to newly created Samaj only.');
    }

    // ── Event Categories ─────────────────────────────────────────

    public function eventCategories()
    {
        $this->requireAdmin();
        return view('admin.event-categories', [
            'categories' => EventCategory::orderBy('sort_order')->get(),
        ]);
    }

    public function storeEventCategory(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:event_categories,name',
            'icon' => 'nullable|string|max:10',
        ]);
        $max = EventCategory::max('sort_order') ?? 0;
        EventCategory::create([
            'name'       => $data['name'],
            'slug'       => Str::slug($data['name']),
            'icon'       => $data['icon'] ?? null,
            'sort_order' => $max + 1,
            'is_active'  => true,
        ]);
        return back()->with('success', 'Event category added.');
    }

    public function updateEventCategory(Request $request, int $id)
    {
        $this->requireAdmin();
        $category = EventCategory::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:event_categories,name,' . $category->id,
            'icon' => 'nullable|string|max:10',
        ]);
        $category->update([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'icon' => $data['icon'] ?? null,
        ]);
        return back()->with('success', 'Event category updated.');
    }

    public function toggleEventCategory(int $id)
    {
        $this->requireAdmin();
        $category = EventCategory::findOrFail($id);
        $category->update(['is_active' => !$category->is_active]);
        return back()->with('success', $category->is_active ? 'Event category enabled.' : 'Event category disabled.');
    }

    public function deleteEventCategory(int $id)
    {
        $this->requireAdmin();
        EventCategory::findOrFail($id)->delete();
        return back()->with('success', 'Event category deleted.');
    }

    // ── Media ──────────────────────────────────────────────────

    public function media(Request $request)
    {
        $this->requireAdmin();
        $baseDir  = public_path('uploads');
        $folders  = ['posts', 'events', 'pages', 'questions', 'recipes', 'profiles', 'stories', 'reels/thumbs'];
        $folder   = $request->query('folder', '');
        $files    = [];
        $total    = 0;

        $scanDir = $folder && in_array($folder, $folders)
            ? $baseDir . '/' . $folder
            : $baseDir;

        if (File::exists($scanDir)) {
            $allFiles = $folder ? File::files($scanDir) : File::allFiles($scanDir);
            foreach ($allFiles as $f) {
                $size    = $f->getSize();
                $total  += $size;
                $relPath = ltrim(str_replace($baseDir, '', $f->getRealPath()), '/\\');
                $files[] = [
                    'name'     => $f->getFilename(),
                    'rel_path' => $relPath,
                    'folder'   => dirname($relPath) === '.' ? '' : dirname($relPath),
                    'url'      => '/uploads/' . str_replace('\\', '/', $relPath),
                    'ext'      => strtolower($f->getExtension()),
                    'size'     => $this->formatBytes($size),
                    'modified' => $f->getMTime(),
                ];
            }
            usort($files, fn($a, $b) => $b['modified'] - $a['modified']);
        }

        return view('admin.media', [
            'files'     => $files,
            'folders'   => $folders,
            'folder'    => $folder,
            'totalSize' => $this->formatBytes($total),
        ]);
    }

    public function uploadMedia(Request $request)
    {
        $this->requireAdmin();
        $request->validate(['files' => 'required', 'files.*' => 'file|max:512000']);
        // Every file is checked before any is stored; 50 MB unless the settings say otherwise.
        foreach ((array) $request->file('files', []) as $candidate) {
            \App\Services\UploadRules::checkLibraryFile($candidate);
        }

        $allowed = ['posts', 'events', 'pages', 'questions', 'recipes', 'profiles', 'stories'];
        $folder  = $request->input('folder', '');
        $subdir  = ($folder && in_array($folder, $allowed)) ? $folder : '';
        $dir     = public_path('uploads' . ($subdir ? '/' . $subdir : ''));
        File::ensureDirectoryExists($dir, 0755);

        foreach ($request->file('files', []) as $file) {
            $name = time() . '_' . Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) . '.' . $file->getClientOriginalExtension();
            $file->move($dir, $name);
        }
        return back()->with('success', 'Files uploaded.');
    }

    public function deleteMedia(Request $request, string $filename)
    {
        $this->requireAdmin();
        // $filename may include a subfolder prefix like "posts/abc.webp" or "stories/video.mp4"
        $rel  = ltrim(str_replace(['..', '//'], '', $filename), '/\\');

        // Try to delete from /public/uploads/ first (images, documents)
        $path = public_path('uploads/' . $rel);

        // If not found in uploads, check /storage/app/public/ (videos stored via store())
        if (!File::exists($path) && str_contains($rel, 'stories/')) {
            $path = storage_path('app/public/' . $rel);
        }

        if (!File::exists($path)) {
            return back()->with('error', 'File not found.');
        }

        try {
            if (File::isDirectory($path)) {
                File::deleteDirectory($path);
            } else {
                File::delete($path);
            }
            return back()->with('success', 'File deleted successfully.');
        } catch (\Exception $e) {
            \Log::error("Media deletion failed: {$path}", ['error' => $e->getMessage()]);
            return back()->with('error', 'Failed to delete file. Check server permissions.');
        }
    }

    // ── Contacts ───────────────────────────────────────────────

    public function contacts()
    {
        $this->requireAdmin();
        return view('admin.contacts', [
            'contacts' => ContactMessage::latest()->paginate(20),
            'unread'   => ContactMessage::whereNull('read_at')->count(),
        ]);
    }

    public function markContactRead(int $id)
    {
        $this->requireAdmin();
        ContactMessage::findOrFail($id)->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function deleteContact(int $id)
    {
        $this->requireAdmin();
        ContactMessage::findOrFail($id)->delete();
        return back()->with('success', 'Message deleted.');
    }

    // ── Newsletter ─────────────────────────────────────────────

    public function newsletter(Request $request)
    {
        $this->requireAdmin();
        $tab = $request->query('tab', 'subscribers');
        return view('admin.newsletter', [
            'subscribers'       => NewsletterSubscriber::latest()->paginate(30),
            'totalSubscribers'  => NewsletterSubscriber::count(),
            'activeSubscribers' => NewsletterSubscriber::where('is_active', true)->count(),
            'templates'         => $templates = NewsletterTemplate::orderByDesc('is_default')->orderBy('id')->get(),
            'previews'          => $templates->mapWithKeys(fn ($t) => [$t->id => app(\App\Services\Newsletter\Mailing::class)->render($t->html_content)])->all(),
            'tab'               => $tab,
        ]);
    }

    public function sendNewsletter(Request $request)
    {
        $this->requireAdmin();

        return redirect('/admin/newsletter/campaigns');
    }

    public function deleteSubscriber(int $id)
    {
        $this->requireAdmin();
        NewsletterSubscriber::findOrFail($id)->delete();
        return back()->with('success', 'Subscriber removed.');
    }

    public function exportSubscribers()
    {
        $this->requireAdmin();
        $subs = NewsletterSubscriber::where('is_active', true)->get(['email', 'name', 'created_at']);
        $csv  = "Email,Name,Subscribed\n";
        foreach ($subs as $s) {
            $csv .= "\"{$s->email}\",\"{$s->name}\",\"{$s->created_at->format('Y-m-d')}\"\n";
        }
        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="subscribers.csv"']);
    }

    public function storeTemplate(Request $request)
    {
        $this->requireAdmin();

        return $this->saveTemplate($request, new NewsletterTemplate());
    }

    public function updateTemplate(Request $request, int $id)
    {
        $this->requireAdmin();

        return $this->saveTemplate($request, NewsletterTemplate::findOrFail($id));
    }

    private function saveTemplate(Request $request, NewsletterTemplate $template)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'subject' => 'required|string|max:255',
            'html_content' => 'required|string|max:200000',
        ]);
        $data['is_default'] = $request->boolean('is_default');
        $template->fill($data)->save();

        if ($data['is_default']) {
            NewsletterTemplate::where('id', '!=', $template->id)->update(['is_default' => false]);
        }

        return redirect('/admin/newsletter?tab=templates')->with('success', 'Template saved.');
    }

    public function deleteTemplate(int $id)
    {
        $this->requireAdmin();
        NewsletterTemplate::findOrFail($id)->delete();
        return back()->with('success', 'Template deleted.');
    }

    public function createTemplate()
    {
        $this->requireAdmin();
        return view('admin.newsletter-templates');
    }

    public function editTemplate(int $id)
    {
        $this->requireAdmin();
        $template = NewsletterTemplate::findOrFail($id);
        return view('admin.newsletter-templates', compact('template'));
    }

    // ── Questions ──────────────────────────────────────────────

    public function questions(Request $request)
    {
        $this->requireAdmin();
        $query = Question::with(['user', 'category'])->withCount('answers')->latest();
        if ($request->filled('status')) $query->where('status', $request->status);
        if ($request->filled('q')) {
            $q = $request->q;
            $query->where(fn($s) => $s->where('title', 'like', "%$q%")->orWhere('content', 'like', "%$q%"));
        }
        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));
        $questions = $query->paginate($perPage);
        $stats = [
            'total'    => Question::count(),
            'open'     => Question::where('status', 'open')->count(),
            'closed'   => Question::where('status', 'closed')->count(),
            'pending'  => Question::where('status', 'pending')->count(),
            'answered' => Question::whereNotNull('best_answer_id')->count(),
        ];
        return view('admin.questions', compact('questions', 'stats'));
    }

    public function updateQuestionStatus(Request $request, int $id)
    {
        $this->requireAdmin();
        Question::findOrFail($id)->update(['status' => $request->status]);
        return back()->with('success', 'Question status updated.');
    }

    public function bulkQuestionAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:open,closed,pending,delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);

        if ($data['action'] === 'delete') {
            foreach (Question::whereIn('id', $data['ids'])->get() as $question) {
                Answer::where('question_id', $question->id)->delete();
                $question->tags()->detach();
                $question->delete();
            }
        } else {
            Question::whereIn('id', $data['ids'])->update(['status' => $data['action']]);
        }

        return back()->with('success', 'Bulk action applied.');
    }

    public function deleteQuestion(int $id)
    {
        $this->requireAdmin();
        $question = Question::findOrFail($id);
        Answer::where('question_id', $id)->delete();
        $question->tags()->detach();
        $question->delete();
        return back()->with('success', 'Question deleted.');
    }

    public function deleteAnswer(int $id)
    {
        $this->requireAdmin();
        $answer   = Answer::findOrFail($id);
        $question = Question::find($answer->question_id);
        $answer->delete();
        if ($question) {
            $question->decrement('answers_count');
            if ($question->best_answer_id === $id) {
                $question->update(['best_answer_id' => null]);
            }
        }
        return back()->with('success', 'Answer deleted.');
    }

    // ── Polls ──────────────────────────────────────────────────

    public function polls(Request $request)
    {
        $this->requireAdmin();

        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));

        $polls = Poll::with(['options', 'author', 'post', 'topic'])
            ->when($request->status === 'active', fn ($q) => $q->where(fn ($q2) => $q2->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->when($request->status === 'expired', fn ($q) => $q->whereNotNull('expires_at')->where('expires_at', '<=', now()))
            ->when($request->category_id, fn ($q) => $q->where('category_id', $request->category_id))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        $topics = Topic::roots()->enabled()->orderBy('sort_order')
            ->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get();

        $stats = [
            'total'   => Poll::count(),
            'active'  => Poll::where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
            'expired' => Poll::whereNotNull('expires_at')->where('expires_at', '<=', now())->count(),
            'votes'   => (int) \Illuminate\Support\Facades\DB::table('poll_options')->sum('votes_count'),
        ];

        return view('admin.polls', compact('polls', 'topics', 'stats'));
    }

    public function storePoll(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'question'       => 'required|string|max:300',
            'options'        => 'required|array|min:2',
            'options.*'      => 'required|string|max:200',
            'allow_multiple' => 'nullable|boolean',
            'expires_at'     => 'nullable|date|after:now',
            'category_id'    => 'nullable|exists:categories,id',
        ]);

        $poll = Poll::create([
            'question'       => $data['question'],
            'author_id'      => auth()->id(),
            'category_id'    => $data['category_id'] ?? null,
            'allow_multiple' => $request->boolean('allow_multiple'),
            'expires_at'     => $data['expires_at'] ?? null,
        ]);

        foreach (array_filter($data['options']) as $opt) {
            $poll->options()->create(['text' => trim($opt), 'votes_count' => 0]);
        }

        return back()->with('success', 'Poll created. Use shortcode [poll:' . $poll->id . '] in any post.');
    }

    public function closePollEarly(int $id)
    {
        $this->requireAdmin();
        Poll::findOrFail($id)->update(['expires_at' => now()]);
        return back()->with('success', 'Poll closed.');
    }

    public function deletePoll(int $id)
    {
        $this->requireAdmin();
        Poll::findOrFail($id)->delete();
        return back()->with('success', 'Poll deleted.');
    }

    public function bulkPollAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:close,delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);

        match ($data['action']) {
            'close'  => Poll::whereIn('id', $data['ids'])->update(['expires_at' => now()]),
            'delete' => Poll::whereIn('id', $data['ids'])->delete(),
        };

        return back()->with('success', 'Bulk action applied.');
    }

    // ── Stories ──────────────────────────────────────────────────

    public function stories(Request $request)
    {
        $this->requireAdmin();

        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));

        $stories = Story::with(['user', 'post', 'highlights'])
            ->withCount('reactions')
            ->when($request->status === 'active', fn ($q) => $q->active())
            ->when($request->status === 'expired', fn ($q) => $q->where('expires_at', '<=', now()))
            ->when($request->media_type, fn ($q) => $q->where('media_type', $request->media_type))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        $counts = [
            'total'   => Story::count(),
            'active'  => Story::active()->count(),
            'expired' => Story::where('expires_at', '<=', now())->count(),
        ];

        return view('admin.stories', compact('stories', 'counts'));
    }

    public function deleteStory(int $id)
    {
        $this->requireAdmin();
        $story = Story::findOrFail($id);

        if ($story->media_url && !$story->post_id) {
            $this->deleteStoryMedia($story->media_url);
        }

        $story->delete();
        return back()->with('success', 'Story deleted.');
    }

    public function bulkStoryAction(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);

        foreach (Story::whereIn('id', $data['ids'])->get() as $story) {
            if ($story->media_url && !$story->post_id) {
                $this->deleteStoryMedia($story->media_url);
            }
            $story->delete();
        }

        return back()->with('success', 'Bulk action applied.');
    }

    // ── Ad Zones ───────────────────────────────────────────────

    public function ads()
    {
        $this->requireAdmin();
        return view('admin.ads', ['adZones' => AdZone::orderBy('position')->get()]);
    }

    public function storeAd(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'position' => 'required|in:header,sidebar,footer,in_content,after_post',
            'code'     => 'required|string',
        ]);
        AdZone::create($data + ['is_active' => true]);
        return back()->with('success', 'Ad zone created.');
    }

    public function updateAd(Request $request, int $id)
    {
        $this->requireAdmin();
        $data = $request->validate(['name' => 'required|string|max:100', 'code' => 'required|string', 'is_active' => 'nullable|boolean']);
        AdZone::findOrFail($id)->update(['name' => $data['name'], 'code' => $data['code'], 'is_active' => $request->boolean('is_active')]);
        return back()->with('success', 'Ad zone updated.');
    }

    public function deleteAd(int $id)
    {
        $this->requireAdmin();
        AdZone::findOrFail($id)->delete();
        return back()->with('success', 'Ad zone deleted.');
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024)    return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 2) . ' MB';
    }
}
