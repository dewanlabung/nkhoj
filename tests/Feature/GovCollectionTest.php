<?php

namespace Tests\Feature;

use App\Domains\GovInfo\Commands\CollectSources;
use App\Domains\GovInfo\Models\CollectedArticle;
use App\Domains\GovInfo\Models\CollectionLog;
use App\Domains\GovInfo\Models\InformationSource;
use App\Domains\GovInfo\Services\Collector;
use App\Domains\GovInfo\Services\FeedParser;
use App\Domains\GovInfo\Services\FetchException;
use App\Domains\GovInfo\Services\HostResolver;
use App\Domains\GovInfo\Services\SafeFetcher;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class GovCollectionTest extends TestCase
{
    use DatabaseTransactions;

    private array $dns = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        CollectedArticle::query()->delete();
        InformationSource::withTrashed()->forceDelete();
        $this->app->instance(HostResolver::class, new class($this->dns) extends HostResolver {
            public function __construct(private array &$dns) {}

            public function addresses(string $host): array
            {
                return $this->dns[$host] ?? ['93.184.216.34'];
            }
        });
    }

    private function source(array $over = []): InformationSource
    {
        $n = Str::lower(Str::random(6));

        return InformationSource::create($over + [
            'key' => "s-$n", 'name_ko' => '고용노동부', 'name_en' => "Ministry $n", 'category' => 'labor',
            'source_url' => 'https://www.moel.go.kr/', 'endpoint_url' => 'https://www.moel.go.kr/rss/notice.do',
            'adapter' => 'rss', 'enabled' => true, 'poll_minutes' => 60,
        ]);
    }

    private function rss(array $items): string
    {
        $xml = '';
        foreach ($items as [$id, $title, $body]) {
            $xml .= "<item><title>$title</title><link>https://www.moel.go.kr/view.do?b=2&amp;a=$id&amp;utm_source=x</link>"
                . "<guid>n-$id</guid><description><![CDATA[$body]]></description><pubDate>2026-12-01 09:00:00</pubDate></item>";
        }

        return "\n<?xml version=\"1.0\" encoding=\"UTF-8\"?><rss version=\"2.0\"><channel><title>t</title>$xml</channel></rss>";
    }

    /** Answers feed requests in order; robots.txt is always missing and takes nothing from the queue. */
    private function answer(array ...$responses): void
    {
        Http::fake(function ($request) use (&$responses) {
            if (str_ends_with($request->url(), '/robots.txt')) {
                return Http::response('', 404);
            }
            $next = array_shift($responses) ?? [500, ''];

            return Http::response($next[1], $next[0], $next[2] ?? []);
        });
    }

    private function fakeFeed(string ...$bodies): void
    {
        $this->answer(...array_map(fn ($body) => [200, $body, ['ETag' => '"v1"']], $bodies));
    }

    public function test_reads_rss_and_atom_as_plain_text_with_stated_dates_only(): void
    {
        $items = (new FeedParser)->parse($this->rss([['1', '외국인 <![CDATA[고용]]>', '<p onclick="x()">안내</p><script>alert(1)</script><br>둘째 &amp; 줄']]), 'https://www.moel.go.kr/rss');
        $this->assertSame("안내\n둘째 & 줄", $items[0]['body']);
        $this->assertSame('2026-12-01 00:00:00', $items[0]['published_at']->utc()->toDateTimeString());

        $atom = (new FeedParser)->parse('<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>A</title><id>1</id><link href="/a"/></entry>'
            . '<entry><title>B</title><id>2</id><link href="javascript:alert(1)"/><updated>soon</updated></entry></feed>', 'https://korea.kr/feed');
        $this->assertSame('https://korea.kr/a', $atom[0]['url']);
        $this->assertNull($atom[1]['url']);
        $this->assertNull($atom[1]['published_at']);

        foreach (['<!DOCTYPE r [<!ENTITY a SYSTEM "file:///etc/passwd">]><rss><channel/></rss>', '<html><body>Blocked</body></html>', 'not xml', ''] as $bad) {
            try {
                (new FeedParser)->parse($bad, 'https://korea.kr/feed');
                $this->fail("Accepted: $bad");
            } catch (FetchException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_collecting_twice_adds_nothing_and_a_change_makes_a_new_version(): void
    {
        $source = $this->source();
        $feed = $this->rss([['1', 'First', 'one'], ['2', 'Second', 'two']]);
        $this->fakeFeed($feed, $feed, $this->rss([['1', 'First (corrected)', 'one']]));
        $collector = app(Collector::class);

        $this->assertSame(2, $collector->collect($source)->added);
        $again = $collector->collect($source);
        $this->assertSame([0, 0, 0], [$again->added, $again->changed, $again->duplicates]);
        $this->assertSame(1, $collector->collect($source)->changed);

        $this->assertSame(2, CollectedArticle::count());
        $article = CollectedArticle::where('title', 'First (corrected)')->firstOrFail();
        $this->assertSame([2, 'changed'], [$article->version, $article->status]);
        $this->assertSame(['First', 'First (corrected)'], $article->versions()->orderBy('version')->pluck('title')->all());
        $this->assertSame('verified', $source->fresh()->verification_status);
        Http::assertSent(fn ($r) => $r->hasHeader('If-None-Match', '"v1"'));
    }

    public function test_the_same_page_from_a_second_source_is_marked_duplicate(): void
    {
        $this->fakeFeed($this->rss([['1', 'Notice', 'x']]), $this->rss([['1', 'Notice again', 'y']]));
        $collector = app(Collector::class);
        $collector->collect($this->source());

        $this->assertSame(1, $collector->collect($this->source())->duplicates);
        $this->assertSame(1, CollectedArticle::where('status', 'duplicate')->whereNotNull('duplicate_of')->count());
        $this->assertSame(Collector::canonical('https://A.kr/p;jsessionid=9?y=2&x=1#top'), Collector::canonical('https://a.kr/p?x=1&y=2&utm_medium=m'));
    }

    public function test_private_addresses_and_other_domains_are_never_requested(): void
    {
        $this->answer([302, '', ['Location' => 'https://evil.example.com/x']], [302, '', ['Location' => 'http://www.moel.go.kr/x']]);
        $source = $this->source();
        $collector = app(Collector::class);

        $this->assertStringContainsString('another domain', $collector->collect($source)->message);
        $this->assertStringContainsString('https', $collector->collect($source)->message);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil') || str_starts_with($r->url(), 'http://'));

        foreach (['127.0.0.1', '10.1.1.1', '192.168.0.1', '169.254.169.254', '100.64.0.1', '224.0.0.1', '0.0.0.0', '::1', 'fd00::1', 'fe80::1', '::ffff:10.0.0.1', '64:ff9b::a00:1'] as $ip) {
            $this->assertFalse(SafeFetcher::isPublicAddress($ip), $ip);
        }
        $this->assertTrue(SafeFetcher::isPublicAddress('211.171.1.1'));
        $this->assertTrue(SafeFetcher::isPublicAddress('2001:4860:4860::8888'));

        $this->dns['intra.moel.go.kr'] = ['93.184.216.34', '10.0.0.5'];
        $this->assertStringContainsString('private', $collector->collect($this->source(['endpoint_url' => 'https://intra.moel.go.kr/rss']))->message);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'intra.moel.go.kr/rss'));
    }

    public function test_robots_rules_are_respected(): void
    {
        $rules = "User-agent: Googlebot\nDisallow: /search/\n\nUser-agent: *\nDisallow: /bbs/\nAllow: /bbs/rss\nDisallow: /*.pdf$";
        foreach (['/rss' => true, '/search/a' => true, '/bbs/1' => false, '/bbs/rss?x=1' => true, '/a/b.pdf' => false, '/a.pdf?d=1' => true] as $path => $allowed) {
            $this->assertSame($allowed, SafeFetcher::robotsPermit($rules, $path), $path);
        }

        Http::fake(['*/robots.txt' => Http::response("User-agent: *\nDisallow: /rss/")]);
        $this->assertStringContainsString('robots', app(Collector::class)->collect($this->source())->message);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'notice.do'));
    }

    public function test_failures_are_recorded_and_wait_longer_each_time(): void
    {
        $this->answer();
        $source = $this->source();
        app(Collector::class)->collect($source);
        app(Collector::class)->collect($source);

        $source->refresh();
        $this->assertSame([2, 'The site answered with error 500.'], [$source->consecutive_failures, $source->last_error]);
        $this->assertFalse(CollectSources::isDue($source));
        $this->travel(3)->hours();
        $this->assertFalse(CollectSources::isDue($source));
        $this->travel(2)->hours();
        $this->assertTrue(CollectSources::isDue($source));
    }

    public function test_the_scheduled_command_takes_only_switched_on_sources_that_are_due(): void
    {
        $this->fakeFeed($this->rss([['1', 'N', 'b']]));
        $due = $this->source();
        $this->source(['enabled' => false]);
        $this->source(['last_checked_at' => null, 'adapter' => 'crawler']);
        $fresh = $this->source();
        $fresh->forceFill(['last_checked_at' => now()])->save();

        $this->artisan('gov:collect')->assertSuccessful();

        $this->assertSame([$due->id], CollectionLog::pluck('source_id')->all());
        $this->assertNotNull(Cache::get(CollectSources::LAST_RUN));
    }

    public function test_admin_tests_collects_and_reads_and_others_cannot(): void
    {
        $this->fakeFeed($this->rss([['1', 'Visible notice', 'text']]), $this->rss([['1', 'Visible notice', 'text']]));
        $source = $this->source(['enabled' => false]);
        $user = fn (string $role) => User::forceCreate(['uuid' => Str::uuid(), 'name' => $role, 'username' => $role . Str::random(6),
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);

        $editor = $user('editor');
        $this->actingAs($editor)->post("/admin/gov-sources/{$source->id}/test")->assertStatus(403);
        $this->actingAs($editor)->post("/admin/gov-sources/{$source->id}/collect")->assertStatus(403);
        $this->actingAs($editor)->get('/admin/gov-sources/articles')->assertStatus(403);

        $admin = $user('admin');
        $this->actingAs($admin)->post("/admin/gov-sources/{$source->id}/test")->assertSessionHas('success');
        $this->assertSame(0, CollectedArticle::count());
        $this->actingAs($admin)->post("/admin/gov-sources/{$source->id}/collect")->assertSessionHas('error');

        $source->update(['enabled' => true]);
        $this->actingAs($admin)->post("/admin/gov-sources/{$source->id}/collect")->assertSessionHas('success');
        $this->actingAs($admin)->get('/admin/gov-sources/articles')->assertOk()->assertSee('Visible notice');
        $this->actingAs($admin)->get("/admin/gov-sources/{$source->id}/edit")->assertOk()->assertSee('Recent runs');
        $this->actingAs($admin)->get('/admin/gov-sources')->assertOk()->assertSee('Collect now');
        $this->actingAs($admin)->get('/admin/rss-feeds')->assertRedirect('/admin/gov-sources');
    }
}
