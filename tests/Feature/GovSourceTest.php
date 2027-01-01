<?php

namespace Tests\Feature;

use App\Domains\GovInfo\Models\GovActivityLog;
use App\Domains\GovInfo\Models\InformationSource;
use App\Domains\GovInfo\Rules\SafeSourceUrl;
use App\Domains\GovInfo\Services\SourceImporter;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class GovSourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        InformationSource::withTrashed()->forceDelete();
        app(SourceImporter::class)->importMissing();
    }

    private function user(string $role = 'admin'): User
    {
        $n = Str::lower(Str::random(8));

        return User::forceCreate(['uuid' => Str::uuid(), 'name' => "U $n", 'username' => "u$n", 'email' => "u$n@example.com",
            'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    private function input(array $over = []): array
    {
        return $over + [
            'name_ko' => '시험', 'name_en' => 'Test Office', 'category' => 'labor',
            'source_url' => 'https://www.example.go.kr/', 'endpoint_url' => 'https://www.example.go.kr/rss',
            'adapter' => 'rss', 'publishing_mode' => 'manual', 'poll_minutes' => 60, 'priority' => 2, 'keywords' => "a, b\nb",
        ];
    }

    public function test_starter_list_arrives_switched_off_and_unverified(): void
    {
        $this->assertSame(23, InformationSource::count());
        $this->assertSame(0, InformationSource::where('enabled', true)->count());
        $this->assertSame(0, InformationSource::where('publishing_mode', '!=', 'manual')->count());
        $this->assertSame(0, InformationSource::where('verification_status', '!=', 'unverified')->count());
    }

    public function test_importing_again_keeps_edits_and_does_not_bring_back_deleted_sources(): void
    {
        InformationSource::where('key', 'topik')->first()->update(['name_en' => 'My TOPIK', 'enabled' => true]);
        InformationSource::where('key', 'hikorea')->first()->delete();

        $this->assertSame(0, app(SourceImporter::class)->importMissing());
        $this->assertSame('My TOPIK', InformationSource::where('key', 'topik')->value('name_en'));
        $this->assertNull(InformationSource::where('key', 'hikorea')->first());
    }

    public function test_only_administrators_can_reach_the_screens(): void
    {
        $id = InformationSource::value('id');
        foreach (['editor', 'author'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get('/admin/gov-sources')->assertStatus(403);
            $this->actingAs($user)->post("/admin/gov-sources/$id/toggle")->assertStatus(403);
            $this->actingAs($user)->post('/admin/gov-sources', $this->input())->assertStatus(403);
            $this->actingAs($user)->delete("/admin/gov-sources/$id")->assertStatus(403);
        }
        $this->assertSame(23, InformationSource::count());
    }

    public function test_admin_adds_edits_switches_and_deletes_with_a_log(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get('/admin/gov-sources')->assertOk()->assertSee('Government sources');
        $this->actingAs($admin)->get('/admin/gov-sources/create')->assertOk();

        $this->actingAs($admin)->post('/admin/gov-sources', $this->input())->assertSessionHas('success');
        $source = InformationSource::where('key', 'test-office')->firstOrFail();
        $this->assertFalse($source->enabled);
        $this->assertSame(['a', 'b'], $source->keywords);
        $this->actingAs($admin)->get("/admin/gov-sources/{$source->id}/edit")->assertOk()->assertSee('Test Office');

        $this->actingAs($admin)->post("/admin/gov-sources/{$source->id}/toggle")->assertSessionHas('success');
        $this->assertTrue($source->fresh()->enabled);

        // Removing the address of a source that needs one switches it off.
        $this->actingAs($admin)->put("/admin/gov-sources/{$source->id}", $this->input(['endpoint_url' => '']))->assertSessionHas('success');
        $this->assertFalse($source->fresh()->enabled);
        $this->actingAs($admin)->post("/admin/gov-sources/{$source->id}/toggle")->assertSessionHas('error');

        $this->actingAs($admin)->delete("/admin/gov-sources/{$source->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($source);
        $this->assertSame(['created', 'enabled', 'updated', 'deleted'],
            GovActivityLog::where('source_id', $source->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_sensitive_categories_cannot_publish_automatically(): void
    {
        $admin = $this->user();

        $this->actingAs($admin)->post('/admin/gov-sources', $this->input(['category' => 'immigration', 'publishing_mode' => 'auto']))
            ->assertSessionHasErrors('publishing_mode');
        $this->actingAs($admin)->post('/admin/gov-sources', $this->input(['category' => 'kiip', 'publishing_mode' => 'auto']))
            ->assertSessionHasNoErrors();
    }

    public function test_only_public_https_addresses_are_accepted(): void
    {
        foreach (['https://www.moel.go.kr/rss/notice.do', 'https://www.mois.go.kr/gpms/view/jsp/rss/rss.jsp?ctxCd=1012', 'https://open.law.go.kr:443/'] as $good) {
            $this->assertTrue(SafeSourceUrl::allows($good), $good);
        }
        foreach (['http://www.moel.go.kr/', 'file:///etc/passwd', 'https://localhost/', 'https://127.0.0.1/', 'https://10.0.0.5/a',
            'https://169.254.169.254/latest', 'https://[::1]/', 'https://2130706433/', 'https://0x7f.0.0.1/', 'https://printer.local/',
            'https://user:pass@example.go.kr/', 'https://example.go.kr:8443/', 'https://exa mple.go.kr/', 'https://evil.com\\@example.go.kr/'] as $bad) {
            $this->assertFalse(SafeSourceUrl::allows($bad), $bad);
        }
    }

    public function test_the_app_sees_only_switched_on_sources_and_no_internal_fields(): void
    {
        $this->getJson('/api/v1/gov-sources')->assertOk()->assertJsonCount(0, 'data');
        InformationSource::where('key', 'moel_notice_rss')->update(['enabled' => true]);

        $response = $this->getJson('/api/v1/gov-sources')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(['key', 'name_ko', 'name_en', 'category', 'website'], array_keys($response->json('data.0')));
    }
}
