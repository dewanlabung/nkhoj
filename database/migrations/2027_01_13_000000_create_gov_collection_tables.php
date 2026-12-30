<?php

use App\Domains\GovInfo\Rules\SafeSourceUrl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('information_sources', 'consecutive_failures')) {
            Schema::table('information_sources', function (Blueprint $table) {
                $table->unsignedSmallInteger('consecutive_failures')->default(0);
                $table->string('etag', 255)->nullable();
                $table->string('last_modified', 100)->nullable();
            });
        }

        if (!Schema::hasTable('collected_articles')) {
            Schema::create('collected_articles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('source_id')->constrained('information_sources')->cascadeOnDelete();
                $table->char('external_hash', 64);
                $table->string('url', 1000)->nullable();
                $table->char('url_hash', 64)->nullable()->index();
                $table->string('title', 500);
                $table->mediumText('body')->nullable();
                $table->timestamp('published_at')->nullable()->index();
                $table->char('content_hash', 64)->index();
                $table->unsignedInteger('version')->default(1);
                $table->string('status', 20)->default('new')->index();
                $table->unsignedBigInteger('duplicate_of')->nullable()->index();
                // Set when published (Milestone 6); unique so one notice can never become two posts.
                $table->unsignedBigInteger('post_id')->nullable()->unique();
                $table->timestamps();
                $table->unique(['source_id', 'external_hash']);
            });
        }

        if (!Schema::hasTable('article_versions')) {
            Schema::create('article_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('article_id')->constrained('collected_articles')->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->string('title', 500);
                $table->mediumText('body')->nullable();
                $table->char('content_hash', 64);
                $table->timestamp('created_at')->nullable();
                $table->unique(['article_id', 'version']);
            });
        }

        if (!Schema::hasTable('collection_logs')) {
            Schema::create('collection_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('source_id')->constrained('information_sources')->cascadeOnDelete();
                $table->string('trigger', 12);
                $table->string('status', 12);
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->unsignedInteger('found')->default(0);
                $table->unsignedInteger('added')->default(0);
                $table->unsignedInteger('changed')->default(0);
                $table->unsignedInteger('duplicates')->default(0);
                $table->string('message', 500)->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        $this->copyOldFeeds();
    }

    /** Feeds saved on the old RSS screen come over switched off. The old table is left as it is. */
    private function copyOldFeeds(): void
    {
        if (!Schema::hasTable('rss_feeds')) {
            return;
        }
        foreach (DB::table('rss_feeds')->get() as $feed) {
            $url = trim((string) $feed->url);
            if (!SafeSourceUrl::allows($url) || DB::table('information_sources')->where('endpoint_url', $url)->exists()) {
                continue;
            }
            DB::table('information_sources')->insert([
                'key' => 'old-feed-' . $feed->id, 'name_ko' => Str::limit($feed->name, 195, ''), 'name_en' => Str::limit($feed->name, 195, ''),
                'category' => 'society', 'category_id' => $feed->category_id ?? null, 'source_url' => $url, 'endpoint_url' => $url,
                'adapter' => 'rss', 'enabled' => false, 'notes' => 'Moved from the old RSS feeds screen.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_logs');
        Schema::dropIfExists('article_versions');
        Schema::dropIfExists('collected_articles');
        Schema::table('information_sources', fn (Blueprint $table) => $table->dropColumn(['consecutive_failures', 'etag', 'last_modified']));
    }
};
