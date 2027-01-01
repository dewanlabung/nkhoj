<?php

namespace App\Providers;

use App\Domains\Blog\Models\Story;
use App\Domains\Blog\Observers\StoryObserver;
use App\Listeners\OutgoingEmailLogSubscriber;
use App\Services\Mail\GmailApiMailTransport;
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
        \App\Services\SecurityRules::registerRateLimiters();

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

        // Phone and desktop alerts for new notices, private messages and followed topics.
        \Illuminate\Support\Facades\Event::listen('eloquent.saved: *', function (string $event, array $data) {
            try {
                app(\App\Domains\Notification\Services\PushTriggers::class)->saved($data[0]);
            } catch (\Throwable $e) {
                report($e); // an alert must never stop what caused it
            }
        });

        // Keep the search index in sync in real time; a full search:rebuild is only
        // needed for backfill or to clear out anything these events ever missed.
        \Illuminate\Support\Facades\Event::listen('eloquent.saved: *', function (string $event, array $data) {
            if ($type = \App\Services\SearchIndexer::typeFor($data[0])) {
                try {
                    \App\Services\SearchIndexer::indexOne($data[0], $type);
                } catch (\Throwable $e) {
                    report($e); // search indexing must never stop someone's edit from saving
                }
            }
        });
        \Illuminate\Support\Facades\Event::listen('eloquent.deleted: *', function (string $event, array $data) {
            if ($type = \App\Services\SearchIndexer::typeFor($data[0])) {
                \App\Services\SearchIndexer::removeOne($type, $data[0]->getKey());
            }
        });

        Relation::morphMap([
            'App\Models\Question'          => \App\Models\QnA\Question::class,
            'App\Models\Category'          => \App\Models\Blog\Category::class,
            'App\Models\Tag'               => \App\Models\Blog\Tag::class,
            'App\Models\Post'              => \App\Models\Blog\Post::class,
            'App\Models\Comment'           => \App\Models\Blog\Comment::class,
            'App\Models\Recipe'            => \App\Domains\Recipes\Models\Recipe::class,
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
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, \App\Listeners\AddPlainTextPart::class);
        Mail::extend('gmail-api', fn() => new GmailApiMailTransport());

        // Apply social OAuth credentials from admin settings
        $auth   = $s['auth'] ?? [];
        $appUrl = rtrim(config('app.url'), '/');
        if (!empty($auth['google_client_id'])) {
            config([
                'services.google.client_id'     => $auth['google_client_id'],
                'services.google.client_secret' => ($auth['google_client_secret'] ?? null) ?: config('services.google.client_secret'),
                'services.google.redirect'       => $appUrl . '/auth/google/callback',
            ]);
        }
        if (!empty($auth['facebook_client_id'])) {
            config([
                'services.facebook.client_id'     => $auth['facebook_client_id'],
                'services.facebook.client_secret' => ($auth['facebook_client_secret'] ?? null) ?: config('services.facebook.client_secret'),
                'services.facebook.redirect'       => $appUrl . '/auth/facebook/callback',
            ]);
        }

        // Apply mail settings so they survive config:cache rebuilds
        \App\Services\Mail\MailConfig::apply($s['email'] ?? []);
    }
}
