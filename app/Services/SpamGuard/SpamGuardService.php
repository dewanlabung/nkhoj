<?php

namespace App\Services\SpamGuard;

use App\Domains\Blog\Models\Comment;
use App\Domains\Blog\Models\ContentReport;
use App\Domains\Blog\Models\Post;
use App\Domains\SpamGuard\Models\SpamCheck;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Settings, the check queue, AI calls, fingerprint matching, behaviour
 * scoring and Spam Control enforcement for AI Spam Guard.
 */
class SpamGuardService
{
    public function __construct(private AiProviderClient $client)
    {
    }

    // ---------------------------------------------------------------
    // Settings
    // ---------------------------------------------------------------

    public function settings(): array
    {
        $stored = app(SiteSettingsService::class)->get()['spam_guard'] ?? [];

        return $stored + [
            'active_provider'       => null,
            'check_images'          => true,
            'checks_per_day'        => 500,
            'examples_per_check'    => 6,
            'check_posts'           => true,
            'check_comments'        => true,
            'check_profiles'        => true,
            'check_questions'       => true,
            'when_to_check'         => 'publish_then_check', // publish_then_check | hold_until_checked
            'hold_account_days'     => 7,
            'monitor_only'          => true,
            'site_policy'           => 'normal', // strict | normal | relaxed
            'custom_rules'          => '',
            'spam_threshold'        => 85,
            'spam_threshold_action' => 'mark_spammer', // mark_spammer | hide_only
            'suspected_threshold'   => 60,
            'spammer_mode'          => 'read_only', // read_only | ban
        ];
    }

    public function saveSettings(array $settings): void
    {
        $current = $this->settings();
        app(SiteSettingsService::class)->merge(['spam_guard' => array_merge($current, $settings)]);
    }

    /** Provider config with the API key decrypted for internal use only (never rendered). */
    public function providerConfig(string $provider): array
    {
        $raw = app(SiteSettingsService::class)->get()['spam_guard']['providers'][$provider] ?? [];

        $apiKey = null;
        if (!empty($raw['api_key'])) {
            try {
                $apiKey = decrypt($raw['api_key']);
            } catch (\Throwable) {
                $apiKey = null;
            }
        }

        return [
            'api_key'          => $apiKey,
            'has_key'          => $apiKey !== null,
            'model'            => $raw['model'] ?? array_key_first(AiProviderClient::DEFAULT_MODELS[$provider]),
            'available_models' => $raw['available_models'] ?? AiProviderClient::DEFAULT_MODELS[$provider],
        ];
    }

    public function saveProviderKey(string $provider, ?string $apiKey, ?string $model, bool $removeKey = false): void
    {
        $settings = app(SiteSettingsService::class)->get();
        $existing = $settings['spam_guard']['providers'][$provider] ?? [];

        if ($removeKey) {
            $existing['api_key'] = null;
        } elseif ($apiKey !== null && $apiKey !== '') {
            $existing['api_key'] = encrypt($apiKey);
        }

        if ($model) {
            $existing['model'] = $model;
        }

        $settings['spam_guard']['providers'][$provider] = $existing;
        app(SiteSettingsService::class)->save($settings);
    }

    public function saveRefreshedModels(string $provider, array $models): void
    {
        $settings = app(SiteSettingsService::class)->get();
        $settings['spam_guard']['providers'][$provider]['available_models'] = $models;
        app(SiteSettingsService::class)->save($settings);
    }

    public function testConnection(string $provider): array
    {
        $config = $this->providerConfig($provider);
        if (!$config['has_key']) {
            return ['ok' => false, 'message' => 'Paste an API key first.'];
        }

        return $this->client->testConnection($provider, $config['model'], $config['api_key']);
    }

    public function refreshModelList(string $provider): array
    {
        $config = $this->providerConfig($provider);
        if (!$config['has_key']) {
            throw new \RuntimeException('Paste an API key first.');
        }

        $models = $this->client->listModels($provider, $config['api_key']);
        $this->saveRefreshedModels($provider, $models);

        return $models;
    }

    // ---------------------------------------------------------------
    // Enqueue
    // ---------------------------------------------------------------

    public function skipsCheck(User $author): bool
    {
        return $author->isMod();
    }

    /** Should new content from this author be held/hidden until it is cleared? */
    public function shouldHold(User $author): bool
    {
        $settings = $this->settings();

        if ($settings['when_to_check'] !== 'hold_until_checked' || $this->skipsCheck($author)) {
            return false;
        }

        $days = (int) $settings['hold_account_days'];
        if ($days <= 0) {
            return true; // 0 holds every member, per the Settings help text
        }

        return $author->created_at && $author->created_at->gt(now()->subDays($days));
    }

    public function enqueue(string $contentType, ?int $checkableId, User $author, string $text, array $imageUrls = []): ?SpamCheck
    {
        if ($this->skipsCheck($author)) {
            return null;
        }

        $fingerprint = $this->fingerprintFor($text);

        return SpamCheck::create([
            'content_type'     => $contentType,
            'checkable_id'     => $checkableId,
            'author_id'        => $author->id,
            'content_snippet'  => Str::limit(trim($text), 2000, ''),
            'content_images'   => $imageUrls ?: null,
            'fingerprint'      => $fingerprint['value'] ?? null,
            'fingerprint_type' => $fingerprint['type'] ?? null,
            'behaviour_score'  => $this->behaviourScore($author),
            'status'           => 'waiting',
        ]);
    }

    /** Enqueue a freshly created/published Post, holding it if the account is new enough to warrant it. */
    public function checkPost(Post $post): void
    {
        $settings = $this->settings();
        if (!$settings['check_posts'] || !$post->author) {
            return;
        }

        $text = $post->title . "\n\n" . (is_array($post->body) ? implode("\n\n", array_column($post->body, 'content')) : (string) $post->body);
        $images = $settings['check_images'] && $post->thumbnail_url ? [$post->thumbnail_url] : [];

        if ($this->shouldHold($post->author)) {
            $post->update(['is_spam_hidden' => true]);
        }

        $this->enqueue('post', $post->id, $post->author, $text, $images);
    }

    public function checkComment(Comment $comment): void
    {
        $settings = $this->settings();
        if (!$settings['check_comments'] || !$comment->author) {
            return;
        }

        if ($this->shouldHold($comment->author)) {
            $comment->update(['is_approved' => false]);
        }

        $this->enqueue('comment', $comment->id, $comment->author, $comment->body);
    }

    /** Enqueue a freshly asked Question, holding it (status=pending) if the account is new enough to warrant it. */
    public function checkQuestion(\App\Domains\QnA\Models\Question $question): void
    {
        $settings = $this->settings();
        if (!$settings['check_questions'] || !$question->user) {
            return;
        }

        $text = $question->title . "\n\n" . (string) $question->content;
        $images = $settings['check_images'] && $question->featured_image ? [$question->featured_image] : [];

        if ($this->shouldHold($question->user)) {
            $question->update(['status' => 'pending']);
        }

        $this->enqueue('question', $question->id, $question->user, $text, $images);
    }

    /** Enqueue a freshly posted Answer, hiding it from readers if the account is new enough to warrant it. */
    public function checkAnswer(\App\Domains\QnA\Models\Answer $answer): void
    {
        $settings = $this->settings();
        if (!$settings['check_questions'] || !$answer->user) {
            return;
        }

        if ($this->shouldHold($answer->user)) {
            $answer->update(['is_spam_hidden' => true]);
        }

        $this->enqueue('answer', $answer->id, $answer->user, $answer->content);
    }

    public function checkProfile(User $user): void
    {
        $settings = $this->settings();
        if (!$settings['check_profiles']) {
            return;
        }

        $text = trim(($user->bio ?? '') . "\n" . ($user->website ?? ''));
        if ($text === '') {
            return;
        }

        $this->enqueue('profile', null, $user, $text);
    }

    private function fingerprintFor(string $text): array
    {
        if (preg_match('/\bhttps?:\/\/[^\s]+/i', $text, $m)) {
            $host = parse_url($m[0], PHP_URL_HOST);
            if ($host) {
                return ['value' => strtolower($host), 'type' => 'url'];
            }
        }

        $normalized = preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($text)));
        if (mb_strlen($normalized) >= 15) {
            return ['value' => hash('sha256', $normalized), 'type' => 'text'];
        }

        return ['value' => null, 'type' => null];
    }

    public function behaviourScore(User $author): int
    {
        $ageDays = $author->created_at ? $author->created_at->diffInDays(now()) : 0;
        $ageComponent = min(60, $ageDays);

        $contentCount = Post::where('author_id', $author->id)->count()
            + Comment::where('user_id', $author->id)->count();
        $activityComponent = min(40, $contentCount * 4);

        // content_reports stores the legacy App\Models\Blog\* class names, not the Domains ones.
        $reportCount = ContentReport::whereHasMorph('reportable', [\App\Models\Blog\Post::class], fn ($q) => $q->where('author_id', $author->id))->count()
            + ContentReport::whereHasMorph('reportable', [\App\Models\Blog\Comment::class], fn ($q) => $q->where('user_id', $author->id))->count();
        $reportPenalty = min(50, $reportCount * 15);

        return max(0, min(100, $ageComponent + $activityComponent - $reportPenalty));
    }

    // ---------------------------------------------------------------
    // Processing
    // ---------------------------------------------------------------

    public function processQueue(int $limit = 50): array
    {
        $settings = $this->settings();
        $provider = $settings['active_provider'];
        $providerConfig = $provider ? $this->providerConfig($provider) : null;

        $dailyLimit = (int) $settings['checks_per_day'];
        $aiChecksToday = SpamCheck::whereNotNull('ai_provider')->whereDate('checked_at', today())->count();

        $processed = 0;
        $caught = 0;
        $failed = 0;

        foreach (SpamCheck::waiting()->oldest()->limit($limit)->get() as $check) {
            $knownMatch = $check->fingerprint ? $this->knownSpamMatch($check->fingerprint, $check->id) : null;

            if ($knownMatch) {
                $this->finish($check, 'spam', 99, 'Matches a previously confirmed spam fingerprint.', null, null, 0, $settings);
                $processed++;
                $caught++;
                continue;
            }

            if ($dailyLimit > 0 && $aiChecksToday >= $dailyLimit) {
                continue; // waits until tomorrow; known spam above is still caught
            }

            if (!$provider || !$providerConfig || !$providerConfig['has_key']) {
                $check->update(['status' => 'skipped', 'error' => 'No AI provider is configured.']);
                $processed++;
                continue;
            }

            try {
                $result = $this->client->check(
                    $provider,
                    $providerConfig['model'],
                    $providerConfig['api_key'],
                    $this->systemPrompt($settings),
                    $this->userPrompt($check, $settings),
                    $settings['check_images'] ? ($check->content_images ?? []) : []
                );

                $this->finish(
                    $check,
                    $result['verdict'],
                    $result['confidence'],
                    $result['reasoning'],
                    $provider,
                    $providerConfig['model'],
                    $result['tokens_used'],
                    $settings
                );

                $aiChecksToday++;
                $processed++;
                if ($result['verdict'] === 'spam') {
                    $caught++;
                }
            } catch (\Throwable $e) {
                $check->update(['status' => 'failed', 'error' => $e->getMessage()]);
                $processed++;
                $failed++;
            }
        }

        return ['processed' => $processed, 'caught' => $caught, 'failed' => $failed];
    }

    private function knownSpamMatch(string $fingerprint, int $excludeId): ?SpamCheck
    {
        return SpamCheck::where('fingerprint', $fingerprint)
            ->where('id', '!=', $excludeId)
            ->where('status', 'done')
            ->where(fn ($q) => $q->where('decision', 'spam')->orWhere(fn ($q2) => $q2->where('verdict', 'spam')->where('confidence', '>=', 85)))
            ->latest()
            ->first();
    }

    private function systemPrompt(array $settings): string
    {
        $policy = match ($settings['site_policy']) {
            'strict'  => 'Strict: self-promotion, links and sales pitches of any kind are not allowed.',
            'relaxed' => 'Relaxed: members may share their own links and products; only flag unsolicited pitches, scams and repeated spam.',
            default   => 'Normal: no ads or link drops; genuine personal content is fine.',
        };

        $rules = trim($settings['custom_rules'] ?? '');

        return <<<PROMPT
            You are a spam filter for a social/blog website. Decide whether a piece of member
            content is spam. Site policy: {$policy}
            {$rules}

            Reply with ONLY a JSON object, no markdown, of the shape:
            {"verdict": "clean" | "suspicious" | "spam", "confidence": 0-100, "reasoning": "one or two sentences"}
            PROMPT;
    }

    private function userPrompt(SpamCheck $check, array $settings): string
    {
        $author = $check->author;
        $lines = [
            "Content type: {$check->contentTypeLabel()}",
            "Author account age (days): " . ($author->created_at ? $author->created_at->diffInDays(now()) : 'unknown'),
            "Author behaviour score (0-100, lower is riskier): {$check->behaviour_score}",
            "Content:\n{$check->content_snippet}",
        ];

        $examples = $this->exampleTextFor($check, (int) $settings['examples_per_check']);
        if ($examples !== '') {
            $lines[] = "Closest examples your team already decided:\n{$examples}";
        }

        return implode("\n\n", $lines);
    }

    /** A simplified stand-in for "closest examples": the most recent decided items of the same content type. */
    private function exampleTextFor(SpamCheck $check, int $count): string
    {
        if ($count <= 0) {
            return '';
        }

        return SpamCheck::whereNotNull('decision')
            ->where('content_type', $check->content_type)
            ->latest('decided_at')
            ->limit($count)
            ->get()
            ->map(fn ($e) => "- [{$e->decision}] " . Str::limit($e->content_snippet, 160))
            ->implode("\n");
    }

    private function finish(SpamCheck $check, string $verdict, int $confidence, string $reasoning, ?string $provider, ?string $model, int $tokens, array $settings): void
    {
        $check->update([
            'verdict'     => $verdict,
            'confidence'  => $confidence,
            'reasoning'   => $reasoning,
            'ai_provider' => $provider,
            'ai_model'    => $model,
            'tokens_used' => $tokens,
            'status'      => 'done',
            'checked_at'  => now(),
        ]);

        $this->applyAction($check->fresh(), $settings);
    }

    private function applyAction(SpamCheck $check, array $settings): void
    {
        if ($settings['monitor_only']) {
            $check->update(['action_taken' => 'monitor']);
            return;
        }

        $author = $check->author;

        if ($check->verdict === 'spam' && $check->confidence >= $settings['spam_threshold']) {
            $this->hideContent($check);

            if ($settings['spam_threshold_action'] === 'mark_spammer') {
                $this->markSpammer($author);
                $check->update(['action_taken' => 'marked_spammer']);
            } else {
                $check->update(['action_taken' => 'hidden']);
            }

            return;
        }

        if (in_array($check->verdict, ['spam', 'suspicious']) && $check->confidence >= $settings['suspected_threshold']) {
            $this->markSuspected($author);
            $check->update(['action_taken' => 'marked_suspected']);
            return;
        }

        $this->releaseIfHeld($check);
        $check->update(['action_taken' => 'no_action']);
    }

    public function hideContent(SpamCheck $check): void
    {
        if ($check->content_type === 'post' && $check->checkable_id) {
            Post::whereKey($check->checkable_id)->update(['is_spam_hidden' => true]);
        } elseif ($check->content_type === 'comment' && $check->checkable_id) {
            Comment::whereKey($check->checkable_id)->update(['is_approved' => false]);
        } elseif ($check->content_type === 'question' && $check->checkable_id) {
            \App\Domains\QnA\Models\Question::whereKey($check->checkable_id)->update(['status' => 'pending']);
        } elseif ($check->content_type === 'answer' && $check->checkable_id) {
            \App\Domains\QnA\Models\Answer::whereKey($check->checkable_id)->update(['is_spam_hidden' => true]);
        }
    }

    public function releaseIfHeld(SpamCheck $check): void
    {
        if ($check->content_type === 'post' && $check->checkable_id) {
            Post::whereKey($check->checkable_id)->update(['is_spam_hidden' => false]);
        } elseif ($check->content_type === 'comment' && $check->checkable_id) {
            Comment::whereKey($check->checkable_id)->update(['is_approved' => true]);
        } elseif ($check->content_type === 'question' && $check->checkable_id) {
            \App\Domains\QnA\Models\Question::whereKey($check->checkable_id)
                ->where('status', 'pending')->update(['status' => 'open']);
        } elseif ($check->content_type === 'answer' && $check->checkable_id) {
            \App\Domains\QnA\Models\Answer::whereKey($check->checkable_id)->update(['is_spam_hidden' => false]);
        }
    }

    public function markSpammer(User $author): void
    {
        if ($author->spam_status === 'spammer') {
            return;
        }

        $author->update(['spam_status' => 'spammer', 'spam_status_at' => now()]);

        $mode = $this->settings()['spammer_mode'] ?? 'read_only';
        if ($mode === 'ban') {
            $author->ban('Marked as spammer by AI Spam Guard.');
        } else {
            $author->update(['is_read_only' => true]);
        }
    }

    public function markSuspected(User $author): void
    {
        if ($author->spam_status === 'spammer') {
            return;
        }

        $author->update(['spam_status' => 'suspected', 'spam_status_at' => now()]);
    }

    public function markRegular(User $author): void
    {
        $author->update(['spam_status' => 'regular', 'spam_status_at' => now(), 'is_read_only' => false]);
        if ($author->isBanned()) {
            $author->unban();
        }
    }

    // ---------------------------------------------------------------
    // Staff decisions (Checks screen)
    // ---------------------------------------------------------------

    public function notSpam(SpamCheck $check, User $staff): void
    {
        $check->update(['decision' => 'not_spam', 'decided_by' => $staff->id, 'decided_at' => now()]);
        $this->releaseIfHeld($check);
    }

    public function markAsSpam(SpamCheck $check, User $staff): void
    {
        if (!$check->fingerprint) {
            $fingerprint = $this->fingerprintFor($check->content_snippet ?? '');
            $check->fingerprint = $fingerprint['value'];
            $check->fingerprint_type = $fingerprint['type'];
        }

        $check->decision = 'spam';
        $check->decided_by = $staff->id;
        $check->decided_at = now();
        $check->verdict = 'spam';
        $check->confidence = $check->confidence ?: 100;
        $check->save();

        $this->hideContent($check);
        $this->markSpammer($check->author);
        $check->update(['action_taken' => 'marked_spammer']);
    }

    // ---------------------------------------------------------------
    // Stats
    // ---------------------------------------------------------------

    public function usageStats(): array
    {
        return [
            'checked_today'      => SpamCheck::whereDate('created_at', today())->count(),
            'caught_30_days'     => SpamCheck::where('verdict', 'spam')->where('checked_at', '>=', now()->subDays(30))->count(),
            'undone_by_team'     => SpamCheck::where('decision', 'not_spam')->whereDate('decided_at', today())->count(),
            'ai_checks_today'    => SpamCheck::whereNotNull('ai_provider')->whereDate('checked_at', today())->count(),
            'waiting'            => SpamCheck::waiting()->count(),
            'tokens_today'       => (int) SpamCheck::whereDate('checked_at', today())->sum('tokens_used'),
            'checks_this_month'  => SpamCheck::whereNotNull('checked_at')->whereMonth('checked_at', now()->month)->whereYear('checked_at', now()->year)->count(),
            'tokens_this_month'  => (int) SpamCheck::whereMonth('checked_at', now()->month)->whereYear('checked_at', now()->year)->sum('tokens_used'),
        ];
    }
}
