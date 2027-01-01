<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Models\QnA\AiPostTopic;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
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

        return view('admin.ai-content', compact('topics', 'categories', 'drafts', 'geminiKey', 'geminiModel', 'geminiModels', 'aiImages'));
    }

    public function storeAiTopic(Request $request)
    {
        $this->requireAdmin();
        AiPostTopic::create([
            'keyword'     => $request->keyword,
            'language'    => $request->language ?? 'both',
            'category_id' => $request->category_id ?: null,
            'rss_source'  => $request->rss_source ?: null,
            'frequency'   => in_array($request->frequency, ['twice_daily', 'daily', 'weekly', 'manual'], true) ? $request->frequency : 'daily',
            'is_active'   => true,
        ]);
        return redirect('/admin/ai-content')->with('success', 'Topic added.');
    }

    public function toggleAiTopic(AiPostTopic $topic)
    {
        $this->requireAdmin();
        $topic->update(['is_active' => !$topic->is_active]);
        return back();
    }

    public function updateAiTopicLanguage(Request $request, AiPostTopic $topic)
    {
        $this->requireAdmin();
        $request->validate(['language' => 'required|in:both,en,ne']);
        $topic->update(['language' => $request->language]);
        return back()->with('success', "Language for \"{$topic->keyword}\" updated.");
    }

    public function switchAllTopicsToNepali()
    {
        $this->requireAdmin();
        $count = AiPostTopic::where('language', '!=', 'ne')->update(['language' => 'ne']);
        return redirect('/admin/ai-content')->with('success', "Switched {$count} topic(s) to Nepali only.");
    }

    public function deleteAiTopic(AiPostTopic $topic)
    {
        $this->requireAdmin();
        $topic->delete();
        return redirect('/admin/ai-content')->with('success', 'Topic deleted.');
    }

    public function runAiTopic(AiPostTopic $topic)
    {
        $this->requireAdmin();
        $exitCode = Artisan::call('ai:generate-posts', ['--topic' => $topic->id, '--force' => true]);
        $output   = trim(Artisan::output());

        if ($exitCode !== 0) {
            $error = $output ?: 'Generation failed. Check your Gemini API key in AI Content settings.';
            return redirect('/admin/ai-content')->with('error', $error);
        }

        $topic->update(['last_run_at' => now()]);
        $msg = $output ?: 'Posts generated for: ' . $topic->keyword;
        return redirect('/admin/ai-content')->with('success', $msg);
    }

    public function runAllAiTopics()
    {
        $this->requireAdmin();
        Artisan::call('ai:generate-posts', ['--force' => true]);
        return redirect('/admin/ai-content')->with('success', 'Generation triggered for all active topics.');
    }

    public function updateGeminiSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['gemini_api_key'] = $request->gemini_api_key;
        $s['gemini_model']   = GenerateAiPost::resolveModel($request->gemini_model);
        $s['ai_generate_images'] = $request->boolean('ai_generate_images');
        $this->settings->save($s);
        return redirect('/admin/ai-content')->with('success', 'AI settings saved.');
    }

    public function publishAiDraft(Post $post)
    {
        $this->requireAdmin();
        $post->update(['status' => 'published', 'published_at' => now()]);
        return back()->with('success', 'Post published.');
    }

    public function deleteAiDraft(Post $post)
    {
        $this->requireAdmin();
        $post->delete();
        return back()->with('success', 'Draft deleted.');
    }
}
