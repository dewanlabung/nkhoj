<?php

namespace App\Providers;

use App\Domains\Blog\Models\Story;
use App\Domains\Blog\Observers\StoryObserver;
use App\Listeners\OutgoingEmailLogSubscriber;
use App\Services\Mail\GmailApiMailTransport;
use App\Services\Mail\GmailClient;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One instance per request, so badges beside names are loaded once.
        $this->app->scoped(\App\Services\Badges\BadgeService::class);
    }

    public function boot(): void
    {
        Story::observe(StoryObserver::class);

        // Publishing or editing content empties the signed-out visitors' page cache.
        foreach (['created', 'updated', 'deleted'] as $change) {
            \Illuminate\Support\Facades\Event::listen("eloquent.{$change}: *", [\App\Support\PageCache::class, 'contentChanged']);
        }

        \Illuminate\Support\Facades\Event::listen('eloquent.created: *', function (string $event, array $data) {
            if ($data[0] instanceof \App\Models\UserEngagement\User) {
                try {
                    app(\App\Services\Hashtags::class)->welcomeNewMember($data[0]);
                } catch (\Throwable $e) {
                    report($e); // sign-up must never fail because of this
                }
            }
        });

        // Wildcard, so it also sees the thin App\Models subclasses of posts, comments and reactions.
        \Illuminate\Support\Facades\Event::listen('eloquent.saved: *', function (string $event, array $data) {
            try {
                app(\App\Services\CoinRewards::class)->saved($data[0]);
            } catch (\Throwable $e) {
                report($e); // coins must never stop someone posting or commenting
            }
        });

        Relation::morphMap([
            'App\Models\Question'          => \App\Models\QnA\Question::class,
            'App\Models\Category'          => \App\Models\Blog\Category::class,
            'App\Models\Tag'               => \App\Models\Blog\Tag::class,
            'App\Models\Post'              => \App\Models\Blog\Post::class,
            'App\Models\Comment'           => \App\Models\Blog\Comment::class,
        ]);

        View::addNamespace('mail', resource_path('views/emails'));
        Event::subscribe(OutgoingEmailLogSubscriber::class);

        $path = storage_path('app/site_settings.json');
        if (!File::exists($path)) return;

        $s = json_decode(File::get($path), true) ?? [];

        // Apply queue driver from admin settings
        if (!empty($s['queue']['connection'])) {
            config(['queue.default' => $s['queue']['connection']]);
        }

        // Register Gmail API custom mailer
        Mail::extend('gmail-api', fn() => new GmailApiMailTransport());

        // Apply social OAuth credentials from admin settings
        $auth   = $s['auth'] ?? [];
        $appUrl = rtrim(config('app.url'), '/');
        if (!empty($auth['google_client_id'])) {
            config([
                'services.google.client_id'     => $auth['google_client_id'],
                'services.google.client_secret' => $auth['google_client_secret'] ?? config('services.google.client_secret'),
                'services.google.redirect'       => $appUrl . '/auth/google/callback',
            ]);
        }
        if (!empty($auth['facebook_client_id'])) {
            config([
                'services.facebook.client_id'     => $auth['facebook_client_id'],
                'services.facebook.client_secret' => $auth['facebook_client_secret'] ?? config('services.facebook.client_secret'),
                'services.facebook.redirect'       => $appUrl . '/auth/facebook/callback',
            ]);
        }

        // Apply mail settings so they survive config:cache rebuilds
        $service = $s['email']['service'] ?? 'smtp';

        if ($service === 'gmail-api' && GmailClient::tokenExists()) {
            config([
                'mail.default'         => 'gmail-api',
                'mail.mailers.gmail-api' => ['transport' => 'gmail-api'],
                'mail.from.address'    => GmailClient::connectedEmail() ?? config('mail.from.address'),
                'mail.from.name'       => $s['email']['title'] ?? config('app.name'),
            ]);
        } elseif (!empty($s['email']['host'])) {
            config([
                'mail.default'                 => 'smtp',
                'mail.mailers.smtp.host'       => $s['email']['host'],
                'mail.mailers.smtp.port'       => $s['email']['port'] ?? 587,
                'mail.mailers.smtp.encryption' => ($s['email']['encryption'] ?? 'tls') === 'none' ? null : ($s['email']['encryption'] ?? 'tls'),
                'mail.mailers.smtp.username'   => $s['email']['username'] ?? '',
                'mail.mailers.smtp.password'   => $s['email']['password'] ?? '',
                'mail.from.address'            => $s['email']['from_address'] ?? config('mail.from.address'),
                'mail.from.name'               => $s['email']['title'] ?? config('app.name'),
            ]);
        }
    }
}
