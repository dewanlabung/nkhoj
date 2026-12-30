<?php

namespace Tests\Feature;

use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Services\VisaProgress;
use App\Domains\Visa\Services\VisaReminders;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisaCenterTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $saved = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-30 12:00:00');
        $path = storage_path('app/site_settings.json');
        $this->saved = File::exists($path) ? File::get($path) : null;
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

    private function journey(): array
    {
        return ['visa_code' => 'E-7-4', 'visa_start' => '2025-07-15', 'visa_end' => '2027-07-15', 'contract_start' => '2026-03-01', 'contract_end' => '2027-02-28',
            'remind' => '1', 'stages' => [['code' => 'E-9', 'start' => '2022-07', 'end' => '2025-07'], ['code' => 'E-7-4', 'start' => '2025-07', 'end' => '2027-07'],
                ['code' => 'F-2-R', 'start' => '2028-08', 'end' => ''], ['code' => '', 'start' => '', 'end' => '']],
            'goal_code' => 'F-5', 'goal_date' => '2031-08', 'income' => 3600, 'income_target' => 5200, 'kiip' => 2];
    }

    public function test_a_member_saves_dates_and_sees_the_countdown_gap_and_hints(): void
    {
        $this->get('/visa')->assertOk()->assertSee('लगइन गर्नुहोस्')->assertSee('E-9');
        $this->post('/visa/me', $this->journey())->assertRedirect('/login');

        $member = $this->user();
        $this->actingAs($member)->post('/visa/me', $this->journey())->assertSessionHasNoErrors()->assertRedirect('/visa');
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('197')->assertSee('60')
            ->assertSee('2027-07 देखि 2028-08 सम्म')->assertSee('KIIP तह 3 पूरा गर्नुहोस्')->assertSee('1,600');
        $this->assertStringNotContainsString('2031-08', DB::table('visa_profiles')->value('details'), 'stored encrypted');

        // Another member sees none of it, and cannot remove it.
        $other = $this->user();
        $this->actingAs($other)->get('/visa')->assertOk()->assertDontSee('2027-07-15');
        $this->actingAs($other)->delete('/visa/me');
        $this->assertSame(1, VisaProfile::where('user_id', $member->id)->count());
        $this->actingAs($member)->delete('/visa/me')->assertRedirect('/visa');
        $this->assertSame(0, VisaProfile::count());

        $this->actingAs($member)->post('/visa/me', ['visa_start' => '2027-01-01', 'visa_end' => '2026-01-01'])->assertSessionHasErrors('visa_end');
    }

    public function test_reminders_are_sent_once_per_step(): void
    {
        $member = $this->user();
        $this->actingAs($member)->post('/visa/me', $this->journey());
        $count = fn () => DB::table('notifications')->where('user_id', $member->id)->where('type', 'visa')->count();

        $reminders = app(VisaReminders::class);
        $this->assertSame(1, $reminders->send(), 'contract is 60 days away; the visa 197 days');
        $this->assertSame(0, $reminders->send());
        $this->travelTo('2027-02-25 12:00:00');
        $this->assertSame(2, $reminders->send(), 'contract inside 7 days, visa inside 180');
        $this->assertSame(3, $count());
        $this->travelTo('2027-09-01 12:00:00');
        $this->assertSame(0, $reminders->send(), 'nothing after the date has passed');
    }

    public function test_the_web_cronjob_sends_reminders(): void
    {
        $member = $this->user();
        $this->actingAs($member)->post('/visa/me', $this->journey());
        // Hosts without a schedule:run crontab drive the daily jobs through /cronjob.php.
        $daily = new \ReflectionMethod(\App\Http\Controllers\CronjobRunController::class, 'runDailyTasks');
        $daily->invoke(app(\App\Http\Controllers\CronjobRunController::class));
        $this->assertSame(1, DB::table('notifications')->where('user_id', $member->id)->where('type', 'visa')->count());
    }

    public function test_admin_configures_a_test_and_members_take_it(): void
    {
        $sample = VisaQuiz::firstWhere('slug', 'e74-sample');
        $member = $this->user();
        $this->actingAs($member)->get('/visa/test/e74-sample')->assertNotFound();
        $this->actingAs($member)->get('/admin/visa')->assertForbidden();
        $this->actingAs($member)->post('/admin/visa/tests', ['title' => 'x'])->assertForbidden();

        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/visa/test/e74-sample')->assertOk()->assertSee('Preview');
        $this->actingAs($admin)->get('/admin/visa')->assertOk()->assertSee($sample->title);
        $this->actingAs($admin)->get("/admin/visa/tests/{$sample->id}")->assertOk();

        $form = ['title' => 'F-2 test', 'slug' => 'f2-test', 'pass_score' => 80, 'is_active' => '1'];
        $this->actingAs($admin)->post('/admin/visa/tests', $form + ['questions_text' => "Age\n- young 23\n- old | 3"])->assertSessionHasErrors('questions_text');
        $this->actingAs($admin)->post('/admin/visa/tests', $form + ['questions_text' => "Age\r\n- 18-24 | 23\r\n- 51+ | 3\r\n\r\nPenalty\r\n- none | 0\r\n- fine | -10"])->assertSessionHasNoErrors();
        $quiz = VisaQuiz::firstWhere('slug', 'f2-test');
        $this->assertSame(-10, $quiz->questions[1]['options'][1]['points']);
        $this->assertSame($quiz->questions, VisaQuiz::parse($quiz->asText()), 'editing keeps every question');
        $this->actingAs($member)->get('/visa/test/f2-test')->assertOk()->assertSee('18-24')->assertSee('जाँच भएको छैन');
    }

    public function test_admin_edits_visa_pages_and_targets_and_apps_read_them(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/visa/types/create')->assertOk();
        $this->actingAs($admin)->post('/admin/visa/types', ['code' => 'D-9', 'name_ko' => '무역경영', 'name_ne' => 'व्यापार', 'group' => 'invest',
            'documents' => "राहदानी\nफोटो", 'source_url' => 'javascript:alert(1)'])->assertSessionHasErrors('source_url');
        $this->actingAs($admin)->post('/admin/visa/types', ['code' => 'D-9', 'name_ko' => '무역경영', 'name_ne' => 'व्यापार', 'group' => 'invest',
            'documents' => "राहदानी\n<b>फोटो</b>", 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->get('/visa/D-9')->assertOk()->assertSee('राहदानी')->assertDontSee('<b>फोटो</b>', false)->assertSee('जाँच भएको छैन');

        $this->actingAs($admin)->post('/admin/visa/targets', ['income' => 4000, 'volunteer' => 50, 'kiip' => 5, 'checklist' => "A\nB"])->assertSessionHasNoErrors();
        $this->assertSame(['A', 'B'], VisaProgress::targets()['checklist']);

        $this->getJson('/api/v1/visa/types')->assertOk()->assertJsonFragment(['code' => 'D-9']);
        $this->getJson('/api/v1/visa/tests')->assertOk()->assertJsonMissing(['slug' => 'e74-sample']);
        $member = $this->user();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me/visa')->assertUnauthorized();
        $token = $member->createToken('app', ['read'])->plainTextToken;
        $this->withToken($token)->putJson('/api/v1/me/visa', $this->journey())->assertForbidden();
        $this->app['auth']->forgetGuards();
        $write = $member->createToken('app', ['read', 'write'])->plainTextToken;
        $this->withToken($write)->putJson('/api/v1/me/visa', $this->journey())->assertOk()->assertJsonPath('data.visa.left', 197)
            ->assertJsonPath('data.timeline.goal.code', 'F-5')->assertJsonMissingPath('data.profile.user_id');
    }
}
