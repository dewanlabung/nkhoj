<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Domains\Blog\Http\Controllers\ThumbnailAiController;
use App\Domains\QnA\Models\AiQuestionTopic;
use App\Domains\QnA\Models\Question;
use App\Domains\Recipes\Models\AiRecipeTopic;
use App\Domains\Recipes\Models\Recipe;
use App\Domains\Recipes\Models\RecipeCategory;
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
        $recipeCategories  = RecipeCategory::active()->get();
        $aiCompletePostsEnabled = !empty($s['ai_complete_posts_enabled']);

        $flaggedPostsCount = Post::where(function ($q) {
            $q->whereNull('seo_title')->orWhere('seo_title', '')
                ->orWhereNull('seo_desc')->orWhere('seo_desc', '')
                ->orWhereNull('sources')->orWhere('sources', '[]')
                ->orWhereNull('article_faq')->orWhere('article_faq', '[]');
        })->count();

        $questionTopics = AiQuestionTopic::with('category')->latest()->get();
        $questionDrafts = Question::with('category')->whereNotNull('ai_question_topic_id')
            ->where('status', 'pending')->latest()->paginate(20, ['*'], 'question_page');
        $aiQuestionEnabled    = !empty($s['ai_question_enabled']);
        $aiQuestionDailyLimit = (int) ($s['ai_question_daily_limit'] ?? 5);
        $aiCommentReplyEnabled = !empty($s['ai_comment_reply_enabled']);

        return view('admin.ai-content', compact(
            'topics', 'categories', 'drafts', 'geminiKey', 'geminiModel', 'geminiModels', 'aiImages',
            'recipeTopics', 'recipeDrafts', 'aiRecipeEnabled', 'aiRecipeDailyLimit', 'recipeCategories',
            'flaggedPostsCount', 'aiCompletePostsEnabled',
            'questionTopics', 'questionDrafts', 'aiQuestionEnabled', 'aiQuestionDailyLimit',
            'aiCommentReplyEnabled',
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
            'attach_poll' => $request->boolean('attach_poll'),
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
        $s['ai_complete_posts_enabled'] = $request->boolean('ai_complete_posts_enabled');
        $s['ai_question_enabled'] = $request->boolean('ai_question_enabled');
        $s['ai_question_daily_limit'] = max(0, min(50, (int) $request->input('ai_question_daily_limit', 5)));
        $s['ai_comment_reply_enabled'] = $request->boolean('ai_comment_reply_enabled');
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

    public function storeAiQuestionTopic(Request $request)
    {
        $this->requireAdmin();
        AiQuestionTopic::create([
            'keyword'      => $request->keyword,
            'instructions' => $request->instructions ?: null,
            'language'     => $request->language ?? 'ne',
            'category_id'  => $request->category_id ?: null,
            'frequency'    => in_array($request->frequency, ['daily', 'weekly', 'manual'], true) ? $request->frequency : 'weekly',
            'is_active'    => true,
        ]);
        return $this->toTab('questions')->with('success', 'Question topic added.');
    }

    public function toggleAiQuestionTopic(AiQuestionTopic $topic)
    {
        $this->requireAdmin();
        $topic->update(['is_active' => !$topic->is_active]);
        return $this->toTab('questions');
    }

    public function deleteAiQuestionTopic(AiQuestionTopic $topic)
    {
        $this->requireAdmin();
        $topic->delete();
        return $this->toTab('questions')->with('success', 'Question topic deleted.');
    }

    public function runAiQuestionTopic(AiQuestionTopic $topic)
    {
        $this->requireAdmin();
        $exitCode = Artisan::call('ai:generate-questions', ['--topic' => $topic->id, '--force' => true]);
        $output   = trim(Artisan::output());

        if ($exitCode !== 0) {
            $error = $output ?: 'Generation failed. Check your Gemini API key in AI Content settings.';
            return $this->toTab('questions')->with('error', $error);
        }

        $topic->update(['last_run_at' => now()]);
        $msg = $output ?: 'Questions generated for: ' . $topic->keyword;
        return $this->toTab('questions')->with('success', $msg);
    }

    public function runAllAiQuestionTopics()
    {
        $this->requireAdmin();
        Artisan::call('ai:generate-questions', ['--force' => true]);
        return $this->toTab('questions')->with('success', 'Question generation triggered for all active topics.');
    }

    public function publishAiQuestionDraft(Question $question)
    {
        $this->requireAdmin();
        $question->update(['status' => 'open']);
        return $this->toTab('questions')->with('success', 'Question published.');
    }

    public function deleteAiQuestionDraft(Question $question)
    {
        $this->requireAdmin();
        $question->delete();
        return $this->toTab('questions')->with('success', 'Draft question deleted.');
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

        ['done' => $done, 'failed' => $failed, 'total' => $total] = $completer->completeFlagged($key, $model, 20);

        $msg = "Completed {$done} post(s) with AI" . ($failed ? ", {$failed} failed" : '.') . ($total === 20 ? ' Run it again for the rest.' : '');
        return back()->with($done ? 'success' : 'error', $done ? $msg : 'No posts were completed; check the Gemini key/model.');
    }

    /**
     * Drafts a suggested reply with AI and returns it as JSON — never posts it. The admin
     * reviews/edits the text in their own reply box and posts it through the normal comment
     * endpoint, so the reply always goes out under their own account.
     */
    public function suggestCommentReply(\App\Domains\Blog\Models\Comment $comment, \App\Services\CommentReplySuggester $suggester)
    {
        $this->requireAdmin();
        if (empty($this->settings->get()['ai_comment_reply_enabled'])) {
            return response()->json(['error' => 'Turn on "AI reply suggestions" in AI Content → Settings first.'], 422);
        }
        [$key, $model] = $this->geminiCreds();
        if (!$key) {
            return response()->json(['error' => 'Set a Gemini API key in AI Content settings first.'], 422);
        }

        try {
            $reply = $suggester->suggest($comment, $key, $model);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'AI suggestion failed: ' . $e->getMessage()], 422);
        }

        return response()->json(['reply' => $reply]);
    }

    /** @return array{0: string, 1: string} [gemini_api_key, gemini_model] */
    private function geminiCreds(): array
    {
        $s = $this->settings->get();
        return [$s['gemini_api_key'] ?? '', GenerateAiPost::resolveModel($s['gemini_model'] ?? null)];
    }
}
