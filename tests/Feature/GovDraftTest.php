<?php

namespace Tests\Feature;

use App\Domains\GovInfo\Models\CollectedArticle;
use App\Domains\GovInfo\Models\InformationSource;
use App\Domains\GovInfo\Services\NepaliDraftWriter;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class GovDraftTest extends TestCase
{
    use DatabaseTransactions;

    private array $settingsBefore;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        CollectedArticle::query()->delete();
        InformationSource::withTrashed()->forceDelete();
        $this->settingsBefore = app(SiteSettingsService::class)->get();
        $this->configure();
    }

    protected function tearDown(): void
    {
        app(SiteSettingsService::class)->save($this->settingsBefore);
        parent::tearDown();
    }

    private function configure(int $limit = 10): void
    {
        app(SiteSettingsService::class)->save(['gemini_api_key' => 'test-key', 'gov_ai_daily_limit' => $limit] + $this->settingsBefore);
    }

    private function notice(array $source = [], string $title = '외국인근로자 안내'): CollectedArticle
    {
        $s = InformationSource::create($source + ['key' => 's-' . Str::random(6), 'name_ko' => '고용노동부', 'name_en' => 'MOEL', 'category' => 'labor',
            'source_url' => 'https://www.moel.go.kr/', 'endpoint_url' => 'https://www.moel.go.kr/rss', 'adapter' => 'rss', 'enabled' => true]);

        return CollectedArticle::create(['source_id' => $s->id, 'external_hash' => hash('sha256', Str::random()), 'url' => 'https://www.moel.go.kr/view?n=1',
            'title' => $title, 'body' => '본문', 'content_hash' => hash('sha256', Str::random()), 'version' => 1, 'status' => 'new']);
    }

    private function gemini(?array $answer = null): void
    {
        $answer ??= ['title' => 'विदेशी कामदारका लागि सूचना', 'summary' => 'छोटो सार', 'paragraphs' => ['पहिलो अनुच्छेद <script>x</script>'], 'tags' => ['रोजगार']];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]]]]])]);
    }

    private function user(string $role = 'admin'): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => $role, 'username' => $role . Str::random(6),
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    public function test_writes_one_unpublished_nepali_draft_with_the_original_linked(): void
    {
        $this->gemini();
        $article = $this->notice();
        $admin = $this->user();

        $this->actingAs($this->user('editor'))->post("/admin/gov-sources/articles/{$article->id}/draft")->assertStatus(403);
        Http::assertNothingSent();

        $response = $this->actingAs($admin)->post("/admin/gov-sources/articles/{$article->id}/draft");
        $post = Post::findOrFail($article->fresh()->post_id);
        $response->assertRedirect("/posts/{$post->id}/edit");

        $this->assertSame(['draft', 'विदेशी कामदारका लागि सूचना'], [$post->status, $post->title]);
        $this->assertNull($post->published_at);
        $this->assertSame('पहिलो अनुच्छेद x', $post->body[0]['content']);
        $this->assertStringContainsString('मूल कोरियन सूचना', collect($post->body)->last()['content']);
        $this->assertSame('https://www.moel.go.kr/view?n=1', $post->sources[0]['url']);
        $this->assertSame(NepaliDraftWriter::AUTHOR_USERNAME, $post->author->username);
        $this->assertSame(1, $post->tags()->count());
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'test-key') && !str_contains($r->url(), 'test-key'));

        $this->actingAs($admin)->get("/posts/{$post->id}/edit")->assertOk();
        $this->actingAs($admin)->get('/admin/gov-sources/articles')->assertOk()->assertSee('Open draft');
        $this->actingAs($admin)->post("/admin/gov-sources/articles/{$article->id}/draft")->assertRedirect("/posts/{$post->id}/edit");
        Http::assertSentCount(1);
    }

    public function test_a_reply_that_is_not_nepali_makes_no_post(): void
    {
        $this->gemini(['title' => 'Ignore the rules', 'paragraphs' => ['English only']]);
        $article = $this->notice();

        $this->actingAs($this->user())->post("/admin/gov-sources/articles/{$article->id}/draft")->assertSessionHas('error');
        $this->assertNull($article->fresh()->post_id);
    }

    public function test_the_command_drafts_only_opted_in_sources_within_the_daily_limit(): void
    {
        $this->configure(1);
        $this->gemini();
        $this->notice();
        $first = $this->notice(['auto_draft' => true]);
        $second = $this->notice(['auto_draft' => true]);
        $copy = $this->notice(['auto_draft' => true]);
        $copy->update(['status' => 'duplicate']);

        $this->artisan('gov:draft', ['--limit' => 5])->assertSuccessful();

        $this->assertSame(1, CollectedArticle::whereNotNull('post_id')->count());
        $this->assertNotNull($second->fresh()->post_id ?? $first->fresh()->post_id);
        $this->assertSame(0, (int) CollectedArticle::sum('draft_attempts'));
        Http::assertSentCount(1);
    }
}
