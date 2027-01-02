<?php

namespace Tests\Feature;

use App\Domains\SiteHealth\Models\SiteHealthAction;
use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Models\LoggingAnalytics\ScheduleLog;
use App\Models\UserEngagement\User;
use App\Services\SiteHealth\FixPlanner;
use App\Services\SiteHealth\GitHubUpgrades;
use App\Services\SiteHealth\HealthCheck;
use App\Services\SiteHealth\SafetyNet;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SiteHealthFixTest extends TestCase
{
    use RefreshDatabase;

    private ?string $savedSettings = null;

    private array $snapshotsBefore = [];

    protected function setUp(): void
    {
        parent::setUp();

        $path = storage_path('app/site_settings.json');
        $this->savedSettings = is_file($path) ? file_get_contents($path) : null;
        file_put_contents($path, json_encode(['security' => ['security_headers_enabled' => false]]));

        $root = storage_path('app/'.SafetyNet::DIR);
        $this->snapshotsBefore = is_dir($root) ? File::directories($root) : [];
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/site_settings.json');
        $this->savedSettings === null ? @unlink($path) : file_put_contents($path, $this->savedSettings);

        $root = storage_path('app/'.SafetyNet::DIR);
        foreach (is_dir($root) ? array_diff(File::directories($root), $this->snapshotsBefore) : [] as $dir) {
            File::deleteDirectory($dir);
        }

        parent::tearDown();
    }

    private function user(string $role = 'admin'): User
    {
        $name = Str::random(8);

        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('right-password-1'), 'role' => $role,
        ]);
    }

    private function headersOn(): bool
    {
        return (bool) (app(SiteSettingsService::class)->get()['security']['security_headers_enabled'] ?? false);
    }

    private function connectGithub(bool $autoPatch = false): void
    {
        app(GitHubUpgrades::class)->saveSettings('owner/site', 'master', 'test-token', $autoPatch);
    }

    /** The scan the owner pasted: Laravel 11 with advisories, a patch-level Sanctum, headers off. */
    private function report(): SiteHealthReport
    {
        return SiteHealthReport::create([
            'mode' => 'online', 'source' => 'test',
            'critical_count' => 0, 'high_count' => 1, 'medium_count' => 1, 'low_count' => 0, 'outdated_count' => 2,
            'findings' => [
                'dependencies' => [
                    'advisories' => [
                        ['ecosystem' => 'composer', 'package' => 'laravel/framework', 'severity' => 'high', 'title' => 'Laravel CRLF injection in default email rule', 'id' => null, 'link' => 'https://github.com/advisories/GHSA-test'],
                        ['ecosystem' => 'composer', 'package' => 'demo/unfixed', 'severity' => 'medium', 'title' => 'No fix yet', 'id' => null, 'link' => null],
                    ],
                    'outdated' => [
                        ['ecosystem' => 'composer', 'package' => 'laravel/framework', 'current' => 'v11.57.2', 'latest' => 'v13.50.0', 'kind' => 'update-possible'],
                        ['ecosystem' => 'composer', 'package' => 'laravel/sanctum', 'current' => 'v4.4.0', 'latest' => 'v4.5.0', 'kind' => 'semver-safe-update'],
                    ],
                    'stale' => false,
                ],
                'defensive' => ['security_headers_on' => false, 'banned_ips' => 0, 'failed_logins_24h' => 0, 'failed_logins_7d' => 0, 'suspected_accounts' => 0, 'spammer_accounts' => 0, 'spam_guard' => []],
                'malware' => [],
                'database' => ['supported' => true, 'total_bytes' => 0, 'table_count' => 0, 'largest_tables' => [], 'optimize_candidates' => [], 'tables_without_index' => []],
                'server' => ['php_version' => '8.4.0', 'required_php' => '^8.2', 'php_satisfies' => true, 'missing_extensions' => [], 'debug_mode_on' => true, 'app_env' => 'production', 'storage_writable' => true],
            ],
        ]);
    }

    public function test_planner_labels_each_row_safe_review_or_manual(): void
    {
        $plan = app(FixPlanner::class)->plan($this->report()->findings);

        $outdated = collect($plan['outdated'])->keyBy('package');
        $this->assertSame('safe', $outdated['laravel/sanctum']['fix']['tier']);
        $this->assertSame(['laravel/sanctum'], $outdated['laravel/sanctum']['fix']['packages']);
        $this->assertSame('review', $outdated['laravel/framework']['fix']['tier']);
        $this->assertSame(['laravel/framework:^13.0'], $outdated['laravel/framework']['fix']['packages']);

        $advisories = collect($plan['advisories'])->keyBy('package');
        $this->assertSame('review', $advisories['laravel/framework']['fix']['tier'], 'A fix only in a new major version needs review');
        $this->assertSame('manual', $advisories['demo/unfixed']['fix']['tier'], 'No newer version: nothing a button can do');

        $this->assertSame(['composer' => ['laravel/sanctum']], $plan['safe_packages']);
        $this->assertSame(['security_headers'], collect($plan['live'])->pluck('key')->all());
        $this->assertTrue(collect($plan['manual'])->contains(fn ($m) => $m['title'] === 'Debug mode is on'));
    }

    public function test_zero_major_packages_are_only_safe_within_the_same_minor(): void
    {
        $planner = app(FixPlanner::class);

        $this->assertSame('safe', $planner->classifyOutdated(['ecosystem' => 'npm', 'package' => '@tailwindcss/forms', 'current' => '0.5.9', 'latest' => '0.5.10'])['tier']);
        $this->assertSame('review', $planner->classifyOutdated(['ecosystem' => 'npm', 'package' => '@tailwindcss/forms', 'current' => '0.5.9', 'latest' => '0.6.0'])['tier']);
        $this->assertSame(['vite@^9.0.0'], $planner->classifyOutdated(['ecosystem' => 'npm', 'package' => 'vite', 'current' => '8.4.6', 'latest' => '9.0.1'])['packages']);
    }

    public function test_security_headers_fix_turns_them_on_with_a_snapshot_and_a_log(): void
    {
        $this->actingAs($this->user())
            ->post('/admin/site-health/fix', ['fix' => 'security_headers'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($this->headersOn());

        $action = SiteHealthAction::sole();
        $this->assertSame('succeeded', $action->status);
        $this->assertNotNull($action->snapshot);
        $this->assertFileExists(app(SafetyNet::class)->path($action->snapshot).'/files/composer.lock');
        $this->assertFileExists(app(SafetyNet::class)->path($action->snapshot).'/files/storage/app/site_settings.json');
        $this->assertTrue(ScheduleLog::where('command', 'site-health:fix security_headers')->exists(), 'Shows in System logs');
    }

    public function test_a_failed_health_check_rolls_the_setting_back(): void
    {
        $this->mock(HealthCheck::class, fn ($mock) => $mock->shouldReceive('run')->andReturn([
            'ok' => false, 'checks' => [['name' => 'database', 'ok' => false, 'detail' => 'Simulated outage']],
        ]));

        $this->actingAs($this->user())
            ->post('/admin/site-health/fix', ['fix' => 'security_headers'])
            ->assertSessionHas('error');

        $this->assertFalse($this->headersOn(), 'The saved settings were put back from the snapshot');
        $this->assertSame('rolled_back', SiteHealthAction::sole()->status);
    }

    public function test_non_admins_cannot_run_any_fix(): void
    {
        $author = $this->user('author');

        $this->actingAs($author)->post('/admin/site-health/fix', ['fix' => 'security_headers'])->assertForbidden();
        $this->actingAs($author)->post('/admin/site-health/fix-all-safe')->assertForbidden();
        $this->actingAs($author)->post('/admin/site-health/upgrade', ['tier' => 'safe', 'ecosystem' => 'composer', 'packages' => ['laravel/sanctum']])->assertForbidden();
        $this->actingAs($author)->post('/admin/site-health/github', ['github_repo' => 'x/y', 'github_branch' => 'master'])->assertForbidden();

        $this->assertFalse($this->headersOn());
        $this->assertSame(0, SiteHealthAction::count());
    }

    public function test_an_unknown_fix_key_is_refused(): void
    {
        $this->actingAs($this->user())->post('/admin/site-health/fix', ['fix' => 'rm_everything'])->assertSessionHasErrors('fix');
        $this->assertSame(0, SiteHealthAction::count());
    }

    public function test_upgrade_without_github_connected_does_not_call_github(): void
    {
        Http::fake();

        $this->actingAs($this->user())
            ->post('/admin/site-health/upgrade', ['tier' => 'safe', 'ecosystem' => 'composer', 'packages' => ['laravel/sanctum']])
            ->assertSessionHas('error');

        Http::assertNothingSent();
        $this->assertSame('failed', SiteHealthAction::sole()->status);
    }

    public function test_upgrade_asks_github_actions_to_run_the_tested_workflow(): void
    {
        $this->connectGithub();
        Http::fake(['api.github.com/*' => Http::response(null, 204)]);

        $this->actingAs($this->user())
            ->post('/admin/site-health/upgrade', ['tier' => 'review', 'ecosystem' => 'composer', 'packages' => ['laravel/framework:^13.0']])
            ->assertSessionHas('success');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST'
            && $r->url() === 'https://api.github.com/repos/owner/site/actions/workflows/site-health-upgrade.yml/dispatches'
            && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r['ref'] === 'master'
            && $r['inputs'] === ['tier' => 'review', 'ecosystem' => 'composer', 'packages' => 'laravel/framework:^13.0', 'source' => 'manual']);

        $this->assertSame('dispatched', SiteHealthAction::sole()->status);
    }

    public function test_package_names_that_are_not_plain_names_are_refused(): void
    {
        $this->connectGithub();
        Http::fake();

        foreach (['laravel/sanctum; rm -rf /', '$(whoami)/x', 'laravel/sanctum:^4 && curl', '../../etc'] as $bad) {
            $action = app(GitHubUpgrades::class)->dispatch('safe', 'composer', [$bad], null);
            $this->assertSame('failed', $action->status, $bad);
        }

        $this->assertSame('failed', app(GitHubUpgrades::class)->dispatch('manual', 'composer', ['laravel/sanctum'], null)->status, 'Manual items never run');
        Http::assertNothingSent();
    }

    public function test_the_token_is_stored_encrypted_kept_when_left_empty_and_removable(): void
    {
        $admin = $this->user();

        $this->actingAs($admin)->post('/admin/site-health/github', ['github_repo' => 'owner/site', 'github_branch' => 'master', 'github_token' => 'secret-token-123'])->assertSessionHas('success');
        $this->assertStringNotContainsString('secret-token-123', file_get_contents(storage_path('app/site_settings.json')));
        $this->assertTrue(app(GitHubUpgrades::class)->configured());

        $this->actingAs($admin)->post('/admin/site-health/github', ['github_repo' => 'owner/site', 'github_branch' => 'master', 'github_token' => '']);
        $this->assertTrue(app(GitHubUpgrades::class)->configured(), 'An empty field keeps the saved token');

        $this->actingAs($admin)->post('/admin/site-health/github', ['github_repo' => 'owner/site', 'github_branch' => 'master', 'remove_token' => '1']);
        $this->assertFalse(app(GitHubUpgrades::class)->configured());
    }

    public function test_fix_all_safe_applies_live_fixes_and_sends_only_safe_packages_to_github(): void
    {
        $this->report();
        $this->connectGithub();
        Http::fake(['api.github.com/*' => Http::response(null, 204)]);

        $this->actingAs($this->user())->post('/admin/site-health/fix-all-safe')->assertSessionHas('success');

        $this->assertTrue($this->headersOn());
        $this->assertEqualsCanonicalizing(['security_headers', 'clear_caches', 'upgrade'], SiteHealthAction::pluck('action')->all());
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r['inputs']['tier'] === 'safe' && $r['inputs']['packages'] === 'laravel/sanctum');
    }

    public function test_weekly_auto_patch_runs_only_when_on_and_at_most_once_a_week(): void
    {
        $this->report();
        Http::fake(['api.github.com/*' => Http::response(null, 204)]);

        $this->connectGithub(autoPatch: false);
        $this->artisan('site-health:auto-patch')->assertSuccessful();
        Http::assertNothingSent();

        $this->connectGithub(autoPatch: true);
        $this->artisan('site-health:auto-patch')->assertSuccessful();
        $this->artisan('site-health:auto-patch')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r['inputs']['source'] === 'auto' && $r['inputs']['tier'] === 'safe');
        $this->assertSame('auto_patch', SiteHealthAction::sole()->action);
    }

    public function test_the_page_shows_labels_fix_buttons_and_guides(): void
    {
        $this->report();

        $this->actingAs($this->user())->get('/admin/site-health')
            ->assertOk()
            ->assertSee('Fix all safe')
            ->assertSee('Fix plan')
            ->assertSee('Safe')
            ->assertSee('Review')
            ->assertSee('Manual')
            ->assertSee('laravel/framework:^13.0')
            ->assertSee('https://laravel.com/docs/13.x/upgrade', false)
            ->assertSee('Debug mode is on')
            ->assertSee('Connect GitHub');
    }

    public function test_health_check_passes_normally_and_fails_on_broken_settings(): void
    {
        $this->assertTrue(app(HealthCheck::class)->run()['ok']);
        $this->artisan('site-health:verify')->assertSuccessful();

        file_put_contents(storage_path('app/site_settings.json'), '{not json');
        $this->assertFalse(app(HealthCheck::class)->run()['ok']);
        $this->artisan('site-health:verify')->assertFailed();
    }

    public function test_snapshots_keep_only_the_newest_five(): void
    {
        $net = app(SafetyNet::class);
        $names = [];
        foreach (range(1, SafetyNet::KEEP + 2) as $i) {
            $names[] = $net->snapshot("keep-test-$i", withDatabase: false)['name'];
            usleep(2000);
        }

        $remaining = collect($net->all())->pluck('name');
        $this->assertLessThanOrEqual(SafetyNet::KEEP, $remaining->count());
        $this->assertContains(end($names), $remaining->all());
    }

    public function test_fix_all_safe_without_github_applies_live_fixes_and_says_what_waits(): void
    {
        $this->report();
        Http::fake();

        $this->actingAs($this->user())->post('/admin/site-health/fix-all-safe')
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'laravel/sanctum') && str_contains($message, 'GitHub is connected'));

        $this->assertTrue($this->headersOn());
        $this->assertFalse(SiteHealthAction::where('status', 'failed')->exists(), 'A missing connection is not logged as a failed fix');
        Http::assertNothingSent();
    }

    public function test_a_failed_upgrade_shows_its_reason_in_fix_history(): void
    {
        $this->actingAs($this->user())
            ->post('/admin/site-health/upgrade', ['tier' => 'safe', 'ecosystem' => 'composer', 'packages' => ['laravel/sanctum']]);

        $this->actingAs($this->user())->get('/admin/site-health')
            ->assertOk()
            ->assertSee('Connect GitHub first');
    }
}
