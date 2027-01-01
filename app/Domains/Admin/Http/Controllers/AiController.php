<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Domains\Blog\Http\Controllers\ThumbnailAiController;
use App\Domains\Recipes\Models\AiRecipeTopic;
use App\Domains\Recipes\Models\Recipe;
use App\Models\QnA\AiPostTopic;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Services\PostContentCompleter;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class AiController extends BaseAdminController
{
    public function __construct(private SiteSettingsService $settings) {}

    public function aiContent()
    {
        $this->requireAdmin();
        $topics     = AiPostTopic::with('category')->latest()->get();
        $categories = Category::orderBy('sort_order')->get();
        $drafts     = Post::with(['author', 'category'])
                        ->where('status', 'draft')
                        ->where(fn ($q) => $q->where('sources', 'like', '%"label":"AI generated"%')
                            // Drafts saved before the sources field held a list.
                            ->orWhere('sources', 'like', '"AI generated%'))
                        ->latest()
                        ->paginate(20);
        $s           = $this->settings->get();
        $geminiKey   = $s['gemini_api_key'] ?? '';
        $geminiModel = GenerateAiPost::resolveModel($s['gemini_model'] ?? null);
        $geminiModels = GenerateAiPost::MODELS;
        $aiImages    = !empty($s['ai_generate_images']);

        $recipeTopics = AiRecipeTopic::with('category')->latest()->get();
        $recipeDrafts = Recipe::with('topic')->whereNotNull('ai_recipe_topic_id')
            ->where('is_published', false)->latest()->paginate(20, ['*'], 'recipe_page');
        $aiRecipeEnabled    = !empty($s['ai_recipe_enabled']);
        $aiRecipeDailyLimit = (int) ($s['ai_recipe_daily_limit'] ?? 5);

        return view('admin.ai-content', compact(
            'topics', 'categories', 'drafts', 'geminiKey', 'geminiModel', 'geminiModels', 'aiImages',
            'recipeTopics', 'recipeDrafts', 'aiRecipeEnabled', 'aiRecipeDailyLimit',
        ));
    }

    public function storeAiTopic(Request $request)
    {
        $this->requireAdmin();
        AiPostTopic::create([
            'keyword'     => $request->keyword,
            'instructions' => $request->instructions ?: null,
            'language'    => $request->language ?? 'both',
            'category_id' => $request->category_id ?: null,
            'rss_source'  => $request->rss_source ?: null,
            'frequency'   => in_array($request->frequency, ['twice_daily', 'daily', 'weekly', 'manual'], true) ? $request->frequency : 'daily',
            'is_active'   => true,
        ]);
        return $this->toTab('posts')->with('success', 'Topic added.');
    }

    public function toggleAiTopic(AiPostTopic $topic)
    {
        $this->requireAdmin();
        $topic->update(['is_active' => !$topic->is_active]);
        return $this->toTab('posts');
    }

    public function updateAiTopicLanguage(Request $request, AiPostTopic $topic)
    {
        $this->requireAdmin();
        $request->validate(['language' => 'required|in:both,en,ne']);
        $topic->update(['language' => $request->language]);
        return $this->toTab('posts')->with('success', "Language for \"{$topic->keyword}\" updated.");
    }

    public function switchAllTopicsToNepali()
    {
        $this->requireAdmin();
        $count = AiPostTopic::where('language', '!=', 'ne')->update(['language' => 'ne']);
        return $this->toTab('posts')->with('success', "Switched {$count} topic(s) to Nepali only.");
    }

    public function deleteAiTopic(AiPostTopic $topic)
    {
        $this->requireAdmin();
        $topic->delete();
        return $this->toTab('posts')->with('success', 'Topic deleted.');
    }

    public function runAiTopic(AiPostTopic $topic)
    {
        $this->requireAdmin();
        $exitCode = Artisan::call('ai:generate-posts', ['--topic' => $topic->id, '--force' => true]);
        $output   = trim(Artisan::output());

        if ($exitCode !== 0) {
            $error = $output ?: 'Generation failed. Check your Gemini API key in AI Content settings.';
            return $this->toTab('posts')->with('error', $error);
        }

        $topic->update(['last_run_at' => now()]);
        $msg = $output ?: 'Posts generated for: ' . $topic->keyword;
        return $this->toTab('posts')->with('success', $msg);
    }

    public function runAllAiTopics()
    {
        $this->requireAdmin();
        Artisan::call('ai:generate-posts', ['--force' => true]);
        return $this->toTab('posts')->with('success', 'Generation triggered for all active topics.');
    }

    public function updateGeminiSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['gemini_api_key'] = $request->gemini_api_key;
        $s['gemini_model']   = GenerateAiPost::resolveModel($request->gemini_model);
        $s['ai_generate_images'] = $request->boolean('ai_generate_images');
        $s['ai_thumbnail_daily_limit'] = max(0, min(200, (int) $request->input('ai_thumbnail_daily_limit', ThumbnailAiController::DEFAULT_DAILY_LIMIT)));
        $s['gov_ai_daily_limit'] = max(0, min(200, (int) $request->input('gov_ai_daily_limit', \App\Domains\GovInfo\Services\NepaliDraftWriter::DEFAULT_DAILY_LIMIT)));
        $s['ai_recipe_enabled'] = $request->boolean('ai_recipe_enabled');
        $s['ai_recipe_daily_limit'] = max(0, min(50, (int) $request->input('ai_recipe_daily_limit', 5)));
        $this->settings->save($s);
        return $this->toTab('settings')->with('success', 'AI settings saved.');
    }

    public function storeAiRecipeTopic(Request $request)
    {
        $this->requireAdmin();
        AiRecipeTopic::create([
            'keyword'      => $request->keyword,
            'instructions' => $request->instructions ?: null,
            'cuisine_type' => $request->cuisine_type ?: null,
            'language'     => $request->language ?? 'ne',
            'category_id'  => $request->category_id ?: null,
            'frequency'    => in_array($request->frequency, ['daily', 'weekly', 'manual'], true) ? $request->frequency : 'weekly',
            'is_active'    => true,
        ]);
        return $this->toTab('recipes')->with('success', 'Recipe topic added.');
    }

    public function toggleAiRecipeTopic(AiRecipeTopic $topic)
    {
        $this->requireAdmin();
        $topic->update(['is_active' => !$topic->is_active]);
        return $this->toTab('recipes');
    }

    public function deleteAiRecipeTopic(AiRecipeTopic $topic)
    {
        $this->requireAdmin();
        $topic->delete();
        return $this->toTab('recipes')->with('success', 'Recipe topic deleted.');
    }

    public function runAiRecipeTopic(AiRecipeTopic $topic)
    {
        $this->requireAdmin();
        $exitCode = Artisan::call('ai:generate-recipes', ['--topic' => $topic->id, '--force' => true]);
        $output   = trim(Artisan::output());

        if ($exitCode !== 0) {
            $error = $output ?: 'Generation failed. Check your Gemini API key in AI Content settings.';
            return $this->toTab('recipes')->with('error', $error);
        }

        $topic->update(['last_run_at' => now()]);
        $msg = $output ?: 'Recipes generated for: ' . $topic->keyword;
        return $this->toTab('recipes')->with('success', $msg);
    }

    public function runAllAiRecipeTopics()
    {
        $this->requireAdmin();
        Artisan::call('ai:generate-recipes', ['--force' => true]);
        return $this->toTab('recipes')->with('success', 'Recipe generation triggered for all active topics.');
    }

    public function publishAiRecipeDraft(Recipe $recipe)
    {
        $this->requireAdmin();
        $recipe->update(['is_published' => true]);
        return $this->toTab('recipes')->with('success', 'Recipe published.');
    }

    public function deleteAiRecipeDraft(Recipe $recipe)
    {
        $this->requireAdmin();
        $recipe->delete();
        return $this->toTab('recipes')->with('success', 'Draft recipe deleted.');
    }

    public function publishAiDraft(Post $post)
    {
        $this->requireAdmin();
        $post->update(['status' => 'published', 'published_at' => now()]);
        return $this->toTab('posts')->with('success', 'Post published.');
    }

    public function deleteAiDraft(Post $post)
    {
        $this->requireAdmin();
        $post->delete();
        return $this->toTab('posts')->with('success', 'Draft deleted.');
    }

    /** Keeps the admin on the tab their action belongs to instead of bouncing back to the default. */
    private function toTab(string $tab)
    {
        return redirect("/admin/ai-content?tab={$tab}");
    }

    /** Re-formats one post's own body into HTML and fills in missing SEO/FAQ/Sources — never invents new facts. */
    public function completePost(Post $post, PostContentCompleter $completer)
    {
        $this->requireAdmin();
        [$key, $model] = $this->geminiCreds();
        if (!$key) {
            return back()->with('error', 'Set a Gemini API key in AI Content settings first.');
        }

        try {
            $completer->applyTo($post, $completer->complete($post, $key, $model));
        } catch (\Throwable $e) {
            return back()->with('error', 'AI completion failed: ' . $e->getMessage());
        }

        return back()->with('success', "Completed \"{$post->title}\" with AI.");
    }

    /** Same as completePost(), run over up to 20 flagged posts per click so one click can't run away. */
    public function completeAllFlagged(PostContentCompleter $completer)
    {
        $this->requireAdmin();
        [$key, $model] = $this->geminiCreds();
        if (!$key) {
            return back()->with('error', 'Set a Gemini API key in AI Content settings first.');
        }

        $posts = Post::where(function ($q) {
            $q->whereNull('seo_title')->orWhere('seo_title', '')
                ->orWhereNull('seo_desc')->orWhere('seo_desc', '')
                ->orWhereNull('sources')->orWhere('sources', '[]')
                ->orWhereNull('article_faq')->orWhere('article_faq', '[]');
        })->limit(20)->get();

        $done = 0;
        $failed = 0;
        foreach ($posts as $post) {
            try {
                $completer->applyTo($post, $completer->complete($post, $key, $model));
                $done++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $msg = "Completed {$done} post(s) with AI" . ($failed ? ", {$failed} failed" : '.') . ($posts->count() === 20 ? ' Run it again for the rest.' : '');
        return back()->with($done ? 'success' : 'error', $done ? $msg : 'No posts were completed; check the Gemini key/model.');
    }

    /** @return array{0: string, 1: string} [gemini_api_key, gemini_model] */
    private function geminiCreds(): array
    {
        $s = $this->settings->get();
        return [$s['gemini_api_key'] ?? '', GenerateAiPost::resolveModel($s['gemini_model'] ?? null)];
    }
}
