<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Models\Comment;
use App\Domains\Blog\Models\Post;
use App\Domains\QnA\Models\Answer;
use App\Domains\QnA\Models\Question;
use App\Domains\SpamGuard\Models\SpamCheck;
use App\Models\UserEngagement\User;
use App\Services\SpamGuard\AiProviderClient;
use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SpamGuardAdminController extends BaseAdminController
{
    public function __construct(private SpamGuardService $spamGuard)
    {
    }

    public function overview()
    {
        $this->requireAdmin();

        $settings = $this->spamGuard->settings();
        $stats = $this->spamGuard->usageStats();
        $provider = $settings['active_provider'];
        $providerConfig = $provider ? $this->spamGuard->providerConfig($provider) : null;

        $recent = SpamCheck::with(['author', 'decidedBy'])->whereNotNull('checked_at')->latest('checked_at')->limit(5)->get();

        return view('admin.spam-guard.overview', compact('settings', 'stats', 'provider', 'providerConfig', 'recent'));
    }

    public function checkNow()
    {
        $this->requireAdmin();
        $result = $this->spamGuard->processQueue(100);
        return back()->with('success', "Checked {$result['processed']} item(s), caught {$result['caught']}, {$result['failed']} failed.");
    }

    public function scanExisting(Request $request)
    {
        $this->requireAdmin();
        $window = $request->input('window', '30'); // 30 | 90 | all
        $since = $window === 'all' ? null : now()->subDays((int) $window);
        $settings = $this->spamGuard->settings();

        $enqueued = 0;

        if ($settings['check_posts']) {
            Post::published()
                ->when($since, fn ($q) => $q->where('published_at', '>=', $since))
                ->whereDoesntHave('author', fn ($q) => $q->whereIn('role', ['admin', 'editor']))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('spam_checks')
                    ->whereColumn('spam_checks.checkable_id', 'posts.id')->where('content_type', 'post'))
                ->with('author')
                ->chunk(200, function ($posts) use (&$enqueued) {
                    foreach ($posts as $post) {
                        if ($post->author && $this->spamGuard->enqueue('post', $post->id, $post->author, $post->title . "\n\n" . strip_tags(is_array($post->body) ? ($post->body['text'] ?? '') : (string) $post->body))) {
                            $enqueued++;
                        }
                    }
                });
        }

        if ($settings['check_comments']) {
            Comment::approved()
                ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('spam_checks')
                    ->whereColumn('spam_checks.checkable_id', 'comments.id')->where('content_type', 'comment'))
                ->with('author')
                ->chunk(200, function ($comments) use (&$enqueued) {
                    foreach ($comments as $comment) {
                        if ($comment->author && $this->spamGuard->enqueue('comment', $comment->id, $comment->author, $comment->body)) {
                            $enqueued++;
                        }
                    }
                });
        }

        if ($settings['check_questions']) {
            Question::where('status', '!=', 'pending')
                ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('spam_checks')
                    ->whereColumn('spam_checks.checkable_id', 'questions.id')->where('content_type', 'question'))
                ->with('user')
                ->chunk(200, function ($questions) use (&$enqueued) {
                    foreach ($questions as $question) {
                        if ($question->user && $this->spamGuard->enqueue('question', $question->id, $question->user, $question->title . "\n\n" . (string) $question->content)) {
                            $enqueued++;
                        }
                    }
                });

            Answer::where('is_spam_hidden', false)
                ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('spam_checks')
                    ->whereColumn('spam_checks.checkable_id', 'answers.id')->where('content_type', 'answer'))
                ->with('user')
                ->chunk(200, function ($answers) use (&$enqueued) {
                    foreach ($answers as $answer) {
                        if ($answer->user && $this->spamGuard->enqueue('answer', $answer->id, $answer->user, $answer->content)) {
                            $enqueued++;
                        }
                    }
                });
        }

        return back()->with('success', "Queued {$enqueued} existing item(s) for checking.");
    }

    public function checks(Request $request)
    {
        $this->requireAdmin();

        $filter = $request->get('filter', 'all');

        $checks = SpamCheck::with(['author', 'decidedBy'])
            ->when($filter === 'spam', fn ($q) => $q->where('verdict', 'spam'))
            ->when($filter === 'suspicious', fn ($q) => $q->where('verdict', 'suspicious'))
            ->when($filter === 'clean', fn ($q) => $q->where('verdict', 'clean'))
            ->when($filter === 'waiting', fn ($q) => $q->where('status', 'waiting'))
            ->when($filter === 'failed', fn ($q) => $q->where('status', 'failed'))
            ->when($filter === 'skipped', fn ($q) => $q->where('status', 'skipped'))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'spam'       => SpamCheck::where('verdict', 'spam')->count(),
            'suspicious' => SpamCheck::where('verdict', 'suspicious')->count(),
            'clean'      => SpamCheck::where('verdict', 'clean')->count(),
            'waiting'    => SpamCheck::waiting()->count(),
            'failed'     => SpamCheck::where('status', 'failed')->count(),
            'skipped'    => SpamCheck::where('status', 'skipped')->count(),
        ];

        return view('admin.spam-guard.checks', compact('checks', 'filter', 'counts'));
    }

    public function notSpam(int $id)
    {
        $this->requireAdmin();
        $this->spamGuard->notSpam(SpamCheck::findOrFail($id), auth()->user());
        return back()->with('success', 'Marked Not Spam and restored the content.');
    }

    public function markSpam(int $id)
    {
        $this->requireAdmin();
        $this->spamGuard->markAsSpam(SpamCheck::findOrFail($id), auth()->user());
        return back()->with('success', 'Marked as Spam.');
    }

    public function campaigns()
    {
        $this->requireAdmin();

        $campaigns = SpamCheck::whereNotNull('fingerprint')
            ->where('verdict', 'spam')
            ->select('fingerprint', 'fingerprint_type', DB::raw('count(distinct author_id) as accounts'), DB::raw('count(*) as items'), DB::raw('max(content_snippet) as sample'))
            ->groupBy('fingerprint', 'fingerprint_type')
            ->having('items', '>', 1)
            ->orderByDesc('items')
            ->paginate(20);

        return view('admin.spam-guard.campaigns', compact('campaigns'));
    }

    public function markCampaignSpammers(Request $request)
    {
        $this->requireAdmin();

        $fingerprint = $request->input('fingerprint');
        $authorIds = SpamCheck::where('fingerprint', $fingerprint)->pluck('author_id')->unique();

        foreach (User::whereIn('id', $authorIds)->get() as $user) {
            $this->spamGuard->markSpammer($user);
        }

        SpamCheck::where('fingerprint', $fingerprint)->where('verdict', 'spam')->get()->each(fn ($c) => $this->spamGuard->hideContent($c));

        return back()->with('success', count($authorIds) . ' account(s) marked as Spammer.');
    }

    public function training(Request $request)
    {
        $this->requireAdmin();

        $filter = $request->get('filter', 'all');

        $examples = SpamCheck::with('decidedBy')
            ->whereNotNull('decision')
            ->when($filter === 'spam', fn ($q) => $q->where('decision', 'spam'))
            ->when($filter === 'not_spam', fn ($q) => $q->where('decision', 'not_spam'))
            ->latest('decided_at')
            ->paginate(25)
            ->withQueryString();

        $counts = [
            'spam'          => SpamCheck::where('decision', 'spam')->count(),
            'not_spam'      => SpamCheck::where('decision', 'not_spam')->count(),
            'known_repeats' => SpamCheck::whereNotNull('fingerprint')->where('verdict', 'spam')->count(),
        ];

        return view('admin.spam-guard.training', compact('examples', 'filter', 'counts'));
    }

    public function removeTrainingExample(int $id)
    {
        $this->requireAdmin();
        SpamCheck::whereKey($id)->update(['decision' => null, 'decided_by' => null, 'decided_at' => null]);
        return back()->with('success', 'Example removed.');
    }

    public function settings()
    {
        $this->requireAdmin();

        $settings = $this->spamGuard->settings();
        $providers = [];
        foreach (AiProviderClient::PROVIDERS as $key => $label) {
            $providers[$key] = $this->spamGuard->providerConfig($key) + ['label' => $label];
        }

        return view('admin.spam-guard.settings', compact('settings', 'providers'));
    }

    public function saveSettings(Request $request)
    {
        $this->requireAdmin();

        $data = $request->validate([
            'active_provider'       => 'nullable|string|in:openai,anthropic,gemini,deepseek,openrouter',
            'check_images'          => 'nullable|boolean',
            'checks_per_day'        => 'nullable|integer|min:0',
            'examples_per_check'    => 'nullable|integer|min:0|max:20',
            'check_posts'           => 'nullable|boolean',
            'check_comments'        => 'nullable|boolean',
            'check_profiles'        => 'nullable|boolean',
            'check_questions'       => 'nullable|boolean',
            'when_to_check'         => 'required|in:publish_then_check,hold_until_checked',
            'hold_account_days'     => 'nullable|integer|min:0',
            'monitor_only'          => 'nullable|boolean',
            'site_policy'           => 'required|in:strict,normal,relaxed',
            'custom_rules'          => 'nullable|string|max:1000',
            'spam_threshold'        => 'required|integer|min:1|max:100',
            'spam_threshold_action' => 'required|in:mark_spammer,hide_only',
            'suspected_threshold'   => 'required|integer|min:1|max:100',
            'spammer_mode'          => 'required|in:read_only,ban',
        ]);

        foreach (['check_images', 'check_posts', 'check_comments', 'check_profiles', 'check_questions', 'monitor_only'] as $bool) {
            $data[$bool] = $request->boolean($bool);
        }

        $this->spamGuard->saveSettings($data);

        return back()->with('success', 'Settings saved.');
    }

    public function saveProviderKey(Request $request, string $provider)
    {
        $this->requireAdmin();

        $data = $request->validate([
            'api_key'    => 'nullable|string|max:300',
            'model'      => 'nullable|string|max:120',
            'remove_key' => 'nullable|boolean',
        ]);

        $this->spamGuard->saveProviderKey($provider, $data['api_key'] ?? null, $data['model'] ?? null, $request->boolean('remove_key'));

        return back()->with('success', ucfirst($provider) . ' settings saved.');
    }

    public function testConnection(string $provider)
    {
        $this->requireAdmin();

        $result = $this->spamGuard->testConnection($provider);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function refreshModels(string $provider)
    {
        $this->requireAdmin();

        try {
            $models = $this->spamGuard->refreshModelList($provider);
            return back()->with('success', 'Fetched ' . count($models) . ' model(s).');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function howItWorks()
    {
        $this->requireAdmin();
        $settings = $this->spamGuard->settings();
        $stats = $this->spamGuard->usageStats();

        return view('admin.spam-guard.how-it-works', compact('settings', 'stats'));
    }
}
