<?php

namespace App\Domains\Blog\Commands;

use App\Services\PostContentCompleter;
use App\Services\SiteSettingsService;
use Illuminate\Console\Command;

/**
 * Scheduled version of the admin "Complete All Flagged" button: same PostContentCompleter,
 * same 20-post cap, same no-invented-facts rule. Off by default — an admin turns it on in
 * Admin → AI Content → Settings, same convention as every other scheduled AI module here.
 */
class CompleteFlaggedPosts extends Command
{
    protected $signature = 'ai:complete-posts';
    protected $description = 'Fill in missing SEO/FAQ/sources on flagged posts using Gemini, from each post\'s own content';

    public function handle(PostContentCompleter $completer): int
    {
        $settings = app(SiteSettingsService::class)->get();
        $geminiKey   = $settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '');
        $geminiModel = GenerateAiPost::resolveModel($settings['gemini_model'] ?? null);

        if (empty($settings['ai_complete_posts_enabled'])) {
            $this->info('Scheduled AI SEO completion is off. Turn it on in Admin → AI Content → Settings.');
            return 0;
        }
        if (empty($geminiKey)) {
            $this->error('No Gemini API key configured. Set it in Admin → AI Content → Settings.');
            return 1;
        }

        ['done' => $done, 'failed' => $failed, 'total' => $total] = $completer->completeFlagged($geminiKey, $geminiModel, 20);

        $this->info("Completed {$done} post(s)" . ($failed ? ", {$failed} failed" : '') . ($total === 0 ? ' (nothing flagged).' : '.'));
        return 0;
    }
}
