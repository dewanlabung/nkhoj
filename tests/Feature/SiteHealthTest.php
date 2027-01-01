<?php

namespace Tests\Feature;

use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Models\UserEngagement\User;
use App\Services\SiteHealth\SiteHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SiteHealthTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'author'): User
    {
        $name = Str::random(8);

        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('right-password-1'), 'role' => $role,
        ]);
    }

    public function test_non_admin_cannot_view_site_health(): void
    {
        $this->actingAs($this->user('author'))->get('/admin/site-health')->assertForbidden();
    }

    public function test_admin_can_view_site_health_with_no_scan_yet(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin/site-health')->assertOk()->assertSee('No scan has run yet');
    }

    public function test_offline_scan_runs_without_network_and_is_recorded(): void
    {
        $report = app(SiteHealthService::class)->scan('offline', 'test');

        $this->assertSame('offline', $report->mode);
        $this->assertTrue($report->findings['dependencies']['stale']);
        $this->assertIsArray($report->findings['malware']);
        $this->assertSame(1, SiteHealthReport::count());
    }

    public function test_admin_can_trigger_an_offline_scan_from_the_page(): void
    {
        $this->actingAs($this->user('admin'))
            ->post('/admin/site-health/run', ['mode' => 'offline'])
            ->assertRedirect();

        $this->assertSame(1, SiteHealthReport::count());
    }

    public function test_malware_scan_flags_a_php_file_inside_an_upload_directory(): void
    {
        $dir = storage_path('app/public/site-health-test');
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/backdoor.php', '<?php echo "hi"; ?>');

        try {
            $findings = app(SiteHealthService::class)->malwareScan();
            $this->assertTrue(collect($findings)->contains(fn ($f) => $f['type'] === 'executable_in_uploads'));
        } finally {
            unlink($dir.'/backdoor.php');
            rmdir($dir);
        }
    }

    /**
     * A report's `findings` JSON round-trips through Eloquent's array cast,
     * so anything built as a Collection (e.g. tables_without_index) comes
     * back as a plain array — this renders a full report to catch a Blade
     * call like ->implode() that only an array cast, not a live Collection,
     * would break.
     */
    public function test_a_full_report_with_findings_renders_without_error(): void
    {
        $findings = [
            'dependencies' => [
                'advisories' => [['ecosystem' => 'composer', 'package' => 'demo/pkg', 'severity' => 'high', 'title' => 'Demo advisory', 'id' => 'CVE-0', 'link' => null]],
                'outdated' => [['ecosystem' => 'npm', 'package' => 'demo', 'current' => '1.0', 'latest' => '2.0', 'kind' => 'update-possible']],
                'stale' => false,
            ],
            'defensive' => app(SiteHealthService::class)->defensiveStatus(),
            'malware' => [['severity' => 'critical', 'type' => 'executable_in_uploads', 'path' => 'storage/app/public/x.php', 'note' => 'test']],
            'database' => [
                'supported' => true, 'total_bytes' => 1048576, 'table_count' => 2,
                'largest_tables' => [['table' => 'users', 'rows' => 10, 'bytes' => 1048576]],
                'optimize_candidates' => [['table' => 'users', 'free_bytes' => 1048576]],
                'tables_without_index' => ['legacy_table'],
            ],
            'server' => app(SiteHealthService::class)->serverChecks(),
        ];

        $report = SiteHealthReport::create([
            'mode' => 'online', 'source' => 'test',
            'critical_count' => 1, 'high_count' => 1, 'medium_count' => 0, 'low_count' => 0, 'outdated_count' => 1,
            'findings' => $findings, 'ai_summary' => 'All clear except one thing to look at.',
        ]);

        // The model's array cast should hand Blade plain arrays, not Collections.
        $this->assertIsArray($report->fresh()->findings['database']['tables_without_index']);

        $this->actingAs($this->user('admin'))->get('/admin/site-health')
            ->assertOk()
            ->assertSee('legacy_table')
            ->assertSee('Demo advisory');
    }

    public function test_optimize_table_refuses_an_unknown_table_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(SiteHealthService::class)->optimizeTable('not_a_real_table; DROP TABLE users');
    }
}
