<?php

namespace Tests\Feature;

use App\Domains\Visa\Models\VisaProposal;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaRule;
use App\Domains\Visa\Models\VisaType;
use App\Domains\Visa\Services\PathFinder;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisaPathTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $saved = null;

    protected function setUp(): void
    {
        parent::setUp();
        $path = storage_path('app/site_settings.json');
        $this->saved = File::exists($path) ? File::get($path) : null;
        app(\App\Services\SiteSettingsService::class)->merge(['gemini_api_key' => 'test-key']);
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/site_settings.json');
        $this->saved === null ? File::delete($path) : File::put($path, $this->saved);
        parent::tearDown();
    }

    private function user(string $role = 'author'): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => 'Name ' . Str::random(4), 'username' => 'u' . Str::random(10),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    private function codes(array $result): array
    {
        return array_map(fn ($r) => implode('>', array_map(fn ($s) => $s['rule']->to_code, $r['steps'])), $result['routes']);
    }

    public function test_routes_follow_the_rules_and_never_suggest_marriage(): void
    {
        $finder = app(PathFinder::class);
        $rules = VisaRule::all();
        $this->assertSame(['E-7-4>F-5', 'E-7-4R>F-2-R>F-5'], $this->codes($finder->find($rules, 'E-9', 'F-5', [])));

        $married = $finder->find($rules, 'E-9', 'F-5', ['married' => 1]);
        $this->assertSame(['F-6>F-5', 'E-7-4>F-5', 'E-7-4R>F-2-R>F-5'], $this->codes($married));

        $route = $finder->find($rules, 'E-9', 'F-5', ['kiip' => 2, 'years_korea' => 5])['routes'][0];
        // E-9 → E-7-4 carries the five conditions of the K-point table.
        $this->assertSame(['met', 'unknown', 'unknown', 'unknown', 'unknown'], array_column($route['steps'][0]['conditions'], 'state'));
        $this->assertSame(['short', 3], [$route['steps'][1]['conditions'][2]['state'], $route['steps'][1]['conditions'][2]['gap']]);

        VisaRule::create(['from_code' => 'E-9', 'to_code' => 'F-2', 'status' => 'forbidden']);
        $blocked = $finder->find(VisaRule::all(), 'E-9', 'F-2', []);
        $this->assertTrue($blocked['forbidden']);
        $this->assertSame(['E-7-4>F-2'], $this->codes($blocked));
    }

    public function test_members_see_switched_on_rules_and_unchecked_ones_carry_a_warning(): void
    {
        $active = VisaRule::where('is_active', true)->count();
        $this->get('/visa/path?from=E-9&to=E-7-4')->assertOk()->assertSee('रोजगारदाताको सिफारिस')->assertSee('⚠ जाँच भएको छैन');
        $this->getJson('/api/v1/visa/rules')->assertOk()->assertJsonCount($active, 'data');

        // Switching a rule off is how an admin hides it.
        VisaRule::where('from_code', 'E-9')->where('to_code', 'E-7-4')->update(['is_active' => false]);
        $this->get('/visa/path?from=E-9&to=E-7-4')->assertOk()->assertSee('भेटिएन')->assertDontSee('रोजगारदाताको सिफारिस');
        $this->getJson('/api/v1/visa/rules')->assertOk()->assertJsonCount($active - 1, 'data');

        // A checked rule shows its date instead of the warning.
        VisaRule::where('from_code', 'E-9')->where('to_code', 'E-7-4')->update(['is_active' => true, 'checked_on' => '2027-01-02']);
        $this->get('/visa/path?from=E-9&to=E-7-4')->assertOk()->assertSee('जाँच: 2027-01-02')->assertDontSee('⚠ जाँच भएको छैन');
    }

    public function test_every_visa_page_has_content_that_is_still_marked_unchecked(): void
    {
        foreach (VisaType::all() as $type) {
            $this->assertNotEmpty($type->lines('requirements'), $type->code);
            $this->assertNotEmpty($type->lines('documents'), $type->code);
            $this->assertNull($type->checked_on, $type->code);
        }
        $this->get('/visa/F-5')->assertOk()->assertSee('५ वर्ष')->assertSee('जाँच भएको छैन');
        $this->assertSame(0, VisaRule::whereNotNull('checked_on')->count(), 'no rule is marked checked before a person checks it');

        // Running it again never overwrites an admin's text.
        VisaType::where('code', 'E-9')->update(['requirements' => 'admin text']);
        (require database_path('migrations/2027_01_24_000000_fill_visa_content.php'))->up();
        $this->assertSame('admin text', VisaType::firstWhere('code', 'E-9')->requirements);
    }

    public function test_the_owners_work_and_student_routes(): void
    {
        $finder = app(PathFinder::class);
        $this->assertContains('F-2-R>F-5', $this->codes($finder->find(VisaRule::all(), 'D-2', 'F-5', [])));
        $this->get('/visa')->assertOk()->assertSee('मुख्य बाटोहरू')->assertSee('विद्यार्थी भिसा')->assertDontSee('E-7-2')->assertSee('href="/visa/E-7-4R"', false);
        $this->get('/visa/E-7-4R')->assertOk();
        $this->get('/visa/path')->assertOk()->assertSee('E-7-4R')->assertDontSee('F-2-7');

        $this->actingAs($this->user('admin'))->post('/admin/visa/targets', ['income' => 0, 'volunteer' => 0, 'kiip' => 5, 'routes' => "New: D-2 > F-5\nnot a route"])->assertSessionHasNoErrors();
        $this->assertSame([['label' => 'New', 'codes' => ['D-2', 'F-5']]], \App\Domains\Visa\Services\VisaProgress::routes());
    }

    public function test_admin_edits_rules(): void
    {
        $member = $this->user();
        $this->actingAs($member)->get('/admin/visa/rules')->assertForbidden();
        $this->actingAs($member)->post('/admin/visa/rules', [])->assertForbidden();
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/visa/rules')->assertOk()->assertSee('E-9 → E-7-4');
        $form = ['from_code' => 'D-10', 'to_code' => 'F-2', 'status' => 'conditional', 'min_months' => 1, 'is_active' => 1];
        $this->actingAs($admin)->post('/admin/visa/rules', $form)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/visa/rules', $form)->assertSessionHasErrors('to_code');
        $this->actingAs($admin)->post('/admin/visa/rules', ['to_code' => 'D-10'] + $form)->assertSessionHasErrors('to_code');
    }

    public function test_rules_fixed_from_official_sources_keep_admin_edits(): void
    {
        $rule = fn (string $from, string $to) => VisaRule::where('from_code', $from)->where('to_code', $to)->firstOrFail();
        // F-2-7 needs 3 years in a row; long-term F-2 needs 5 years on E-1 to E-7 and KIIP 4; E-7-4R needs 3 years in the region.
        $this->assertSame(36, $rule('E-7', 'F-2')->min_months);
        $this->assertSame(60, $rule('E-7-4', 'F-2')->min_months);
        $this->assertContains(['fact' => 'kiip', 'op' => '>=', 'value' => 4], array_map(fn ($c) => array_diff_key($c, ['label' => 1]), $rule('E-7-4', 'F-2')->conditionList()));
        $this->assertSame(36, $rule('E-7-4R', 'F-2-R')->min_months);
        $this->assertNotNull($rule('E-7-4R', 'F-2-R')->source_url);
        $this->assertSame(0, VisaRule::whereNotNull('checked_on')->count(), 'fixing a rule never marks it checked');

        // 2026 income bands: six of them.
        $quiz = VisaQuiz::where('slug', 'k-point-e74')->firstOrFail();
        $income = collect($quiz->questions)->firstWhere('key', 'income_avg');
        $this->assertSame([50, 65, 80, 95, 110, 120], array_column($income['options'], 'points'));
        $this->assertSame($quiz->questions, VisaQuiz::parse($quiz->asText()));

        // Running it again leaves an admin's own edits alone.
        $rule('E-7', 'F-2')->update(['min_months' => 30]);
        $rule('E-7-4', 'F-2')->update(['min_months' => 36, 'conditions' => 'बसाइ अवधि र आम्दानीको शर्त', 'checked_on' => now()]);
        (require database_path('migrations/2027_02_15_000000_fix_visa_rules_from_official_sources.php'))->up();
        $this->assertSame(30, $rule('E-7', 'F-2')->min_months);
        $this->assertSame(36, $rule('E-7-4', 'F-2')->min_months);
    }

    public function test_the_ai_only_suggests_and_a_person_applies(): void
    {
        $answer = ['items' => [
            ['kind' => 'field', 'field' => 'documents', 'value' => "राहदानी\n<script>x</script>फोटो", 'quote' => '여권 및 사진'],
            ['kind' => 'rule', 'from' => 'E-9', 'to' => 'E-7-4', 'status' => 'conditional', 'min_months' => 48, 'conditions' => 'kiip >= 2 | KIIP तह २', 'quote' => 'not in the document'],
            ['kind' => 'test', 'title' => 'E-7-4 official', 'pass_score' => 200, 'questions' => "उमेर\n- क | 10\n- ख | 20", 'quote' => '점수표'],
            ['kind' => 'rule', 'from' => 'E-9', 'to' => 'Z-9', 'status' => 'open', 'quote' => '여권'],
            ['kind' => 'field', 'field' => 'is_active', 'value' => '0', 'quote' => '여권'],
            ['kind' => 'field', 'field' => 'summary', 'value' => 'no evidence'],
        ]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]]]]])]);

        $admin = $this->user('admin');
        $form = ['visa_code' => 'E-9', 'source_label' => 'Manual', 'source_url' => 'https://www.hikorea.go.kr/x', 'text' => '필요 서류: 여권 및 사진. 점수표 참고.'];
        $this->actingAs($this->user())->post('/admin/visa/updates', $form)->assertForbidden();
        $this->actingAs($admin)->get('/admin/visa/updates')->assertOk();
        $before = VisaType::firstWhere('code', 'E-9')->documents;
        $this->actingAs($admin)->post('/admin/visa/updates', $form)->assertSessionHasNoErrors();
        $proposal = VisaProposal::latest('id')->first();
        $this->assertSame(['field', 'rule', 'test'], array_column($proposal->items, 'kind'), 'unknown codes, fields and unquoted items are dropped');
        $this->assertSame([true, false, true], array_column($proposal->items, 'found'));
        $this->assertSame($before, VisaType::firstWhere('code', 'E-9')->documents, 'nothing changes before approval');
        $this->actingAs($admin)->get("/admin/visa/updates/{$proposal->id}")->assertOk()->assertSee('not found');

        // Tell members on this visa, apply the document list and the test, leave the doubtful rule.
        $member = $this->user();
        $this->actingAs($member)->post('/visa/me', ['visa_code' => 'E-9', 'remind' => 1]);
        $this->actingAs($admin)->post("/admin/visa/updates/{$proposal->id}", ['action' => 'apply', 'accept' => [0, 2], 'verified' => 1, 'notify' => 1])->assertSessionHas('success');
        $type = VisaType::firstWhere('code', 'E-9');
        $this->assertSame("राहदानी\nxफोटो", $type->documents);
        $this->assertNotNull($type->checked_on);
        $this->assertNull(VisaRule::where('from_code', 'E-9')->where('to_code', 'E-7-4')->value('checked_on'));
        $this->assertFalse(VisaQuiz::firstWhere('title', 'E-7-4 official')->is_active);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $member->id)->where('type', 'visa')->count());
        $this->actingAs($admin)->post("/admin/visa/updates/{$proposal->id}", ['action' => 'apply', 'accept' => [1]])->assertSessionHas('error');

        $this->actingAs($admin)->post('/admin/visa/updates', ['visa_code' => 'E-9', 'source_label' => 'pdf', 'pdf' => UploadedFile::fake()->createWithContent('m.pdf', "%PDF-1.4\n%x")])->assertSessionHasNoErrors();
        Http::assertSent(fn ($r) => ($r['contents'][0]['parts'][1]['inline_data']['mime_type'] ?? '') === 'application/pdf' && $r->header('x-goog-api-key') === ['test-key']);
        $this->actingAs($admin)->post('/admin/visa/updates', ['visa_code' => 'E-9', 'source_label' => 'x', 'pdf' => UploadedFile::fake()->createWithContent('a.exe', 'MZ')])->assertSessionHasErrors('pdf');
    }

    public function test_next_visa_and_goal_bars_use_rules_and_the_members_own_numbers(): void
    {
        $member = $this->user();
        VisaRule::updateOrCreate(['from_code' => 'E-9', 'to_code' => 'E-7-4'], ['status' => 'conditional', 'min_months' => 48, 'conditions' => "kiip >= 2 | KIIP 2\nकम्पनीको सिफारिस", 'checked_on' => now(), 'is_active' => true]);
        $this->actingAs($member)->put('/visa/dates', ['visa_code' => 'E-9', 'visa_end' => '2027-07-15'])->assertSessionHasNoErrors();
        $this->actingAs($member)->put('/visa/goal', ['next_code' => 'E-7-4', 'next_date' => '2027-08', 'goal_code' => 'F-5', 'goal_date' => '2031-08',
            'stages' => [['code' => 'E-9', 'start' => now()->subYears(2)->format('Y-m'), 'end' => '2027-07']], 'need' => ['goal' => ['income' => 5000, 'kiip' => 5]]])->assertSessionHasNoErrors();
        $this->actingAs($member)->put('/visa/readiness', ['year' => now('Asia/Seoul')->year, 'income' => 2500, 'kiip' => 1, 'age' => 29]);

        $profile = \App\Domains\Visa\Models\VisaProfile::firstWhere('user_id', $member->id);
        [$next, $goal] = app(\App\Domains\Visa\Services\VisaPlan::class)->targets($profile, VisaRule::visible()->get());
        $this->assertSame(['E-7-4', 'kiip', 50, 'rule'], [$next['code'], $next['bars'][0]['measure'], $next['bars'][0]['percent'], $next['bars'][0]['source']]);
        $this->assertSame('months_on_visa', $next['bars'][1]['measure']);
        $this->assertSame(['कम्पनीको सिफारिस'], $next['notes']);
        $this->assertSame(['income', 50, 'mine'], [$goal['bars'][0]['measure'], $goal['bars'][0]['percent'], $goal['bars'][0]['source']]);

        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('अर्को कदम')->assertSee('अर्को भिसा र अन्तिम लक्ष्य')->assertSee('तयारीको अवस्था')->assertSee('उमेर 29')->assertSee('लक्ष्य वर्ष 2031')
            ->assertDontSee('सम्म कुनै भिसा राखिएको छैन');
        $this->actingAs($member)->put('/visa/goal', ['next_code' => 'X-1'])->assertSessionHasErrorsIn('goal', 'next_code');
    }

    public function test_the_watcher_turns_a_visa_notice_into_a_suggestion_that_members_see_only_after_approval(): void
    {
        $source = \App\Domains\GovInfo\Models\InformationSource::create(['key' => 'w-' . uniqid(), 'name_ko' => '법무부', 'category' => 'immigration', 'source_url' => 'https://www.moj.go.kr', 'adapter' => 'rss', 'publishing_mode' => 'manual', 'verification_status' => 'verified', 'enabled' => true, 'poll_minutes' => 60, 'priority' => 5]);
        $make = fn (string $title) => \App\Domains\GovInfo\Models\CollectedArticle::create(['source_id' => $source->id, 'external_hash' => hash('sha256', $title), 'url' => 'https://www.moj.go.kr/n', 'url_hash' => hash('sha256', $title), 'title' => $title, 'body' => '숙련기능인력 연장 서류 간소화', 'content_hash' => hash('sha256', $title), 'version' => 1, 'status' => 'new']);
        $visa = $make('숙련기능인력 제도 개선 ' . uniqid());
        $other = \App\Domains\GovInfo\Models\CollectedArticle::create(['source_id' => $source->id, 'external_hash' => hash('sha256', 'x' . uniqid()), 'url' => 'https://www.moj.go.kr/o', 'url_hash' => hash('sha256', 'o' . uniqid()), 'title' => '청사 공사 안내', 'body' => '주차장', 'content_hash' => hash('sha256', 'o'), 'version' => 1, 'status' => 'new']);
        $this->assertSame(['E-7-4'], \App\Domains\Visa\Services\VisaNoticeWatch::codes('숙련기능인력', ['E-7', 'E-7-4']));
        $this->assertSame(['E-7-4'], \App\Domains\Visa\Services\VisaNoticeWatch::codes('E-7-4 안내', ['E-7', 'E-7-4']));

        app(\App\Services\SiteSettingsService::class)->merge(['gemini_api_key' => 'test-key']);
        \Illuminate\Support\Facades\Http::fake(['*generativelanguage*' => \Illuminate\Support\Facades\Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['items' => [['kind' => 'field', 'field' => 'changes', 'value' => 'कागजात घटाइएको', 'quote' => '서류 간소화']]])]]]]]])]);
        $this->artisan('visa:watch')->assertSuccessful();

        $this->assertNotNull($visa->fresh()->visa_checked_at);
        $this->assertNotNull($other->fresh()->visa_checked_at);
        $proposal = \App\Domains\Visa\Models\VisaProposal::where('source_label', $visa->title)->firstOrFail();
        $this->assertSame(['E-7-4', 'pending'], [$proposal->visa_code, $proposal->status]);
        $this->get('/visa')->assertOk();
        $this->assertFalse(\App\Domains\Visa\Services\VisaNoticeWatch::approved()->contains('source_label', $visa->title));
        $proposal->update(['status' => 'applied', 'decided_at' => now()]);
        $this->assertTrue(\App\Domains\Visa\Services\VisaNoticeWatch::approved()->contains('source_label', $visa->title));
    }
}
