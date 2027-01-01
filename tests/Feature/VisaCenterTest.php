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
use Illuminate\Support\Facades\Http;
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

    public function test_each_set_dialog_saves_only_its_own_fields(): void
    {
        $member = $this->user();
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('dlg-dates', false)->assertSee('dlg-goal', false)->assertSee('dlg-readiness', false);
        $this->actingAs($member)->put('/visa/goal', ['visa_code' => 'E-9', 'goal_code' => 'F-5', 'goal_date' => '2031-08', 'entry_date' => '2022-08-10',
            'stages' => [['code' => 'E-9', 'start' => '2022-08', 'end' => '2026-08']]])->assertSessionHasNoErrors();
        $this->actingAs($member)->put('/visa/dates', ['visa_end' => '2027-07-15', 'contract_end' => '2027-02-28', 'mismatch' => '0', 'remind' => '1'])->assertSessionHasNoErrors();
        $profile = fn () => VisaProfile::firstWhere('user_id', $member->id);
        $this->assertSame(['E-9', '2027-07-15', 'F-5', '2022-08-10'], [$profile()->visa_code, $profile()->visa_end->format('Y-m-d'), $profile()->details['goal_code'], $profile()->details['entry_date']]);

        // Ends 137 days apart: warned without the tick. The page shows the breakdown and the journey.
        $this->actingAs($member)->get('/visa')->assertSee('137 दिनको फरक')->assertSee('0 वर्ष 6 महिना 15 दिन')->assertSee('कोरिया प्रवेश')->assertSee('कानुनी ग्यारेन्टी होइन');
        $this->actingAs($member)->put('/visa/dates', ['visa_end' => '2027-07-15', 'contract_end' => '2027-07-01', 'mismatch' => '0']);
        $this->actingAs($member)->get('/visa')->assertDontSee('श्रम करारको म्याद मिल्दैन</strong>', false);
        $this->actingAs($member)->put('/visa/dates', ['visa_end' => '2027-07-15', 'contract_end' => '2027-07-01', 'mismatch' => '1']);
        $this->actingAs($member)->get('/visa')->assertSee('श्रम करारको म्याद मिल्दैन</strong>', false);
        $this->assertSame('F-5', $profile()->details['goal_code'], 'saving dates leaves the goal alone');

        // Bad or impossible dates are refused in that dialog's own error bag.
        foreach (['07/15/2027', '2027-02-30', '2027-13-01'] as $bad) {
            $this->actingAs($member)->put('/visa/dates', ['visa_end' => $bad])->assertSessionHasErrorsIn('dates', 'visa_end');
        }
        $this->actingAs($member)->put('/visa/dates', ['visa_start' => '2027-01-02', 'visa_end' => '2027-01-01'])->assertSessionHasErrorsIn('dates', 'visa_end');
        $this->actingAs($member)->put('/visa/dates', ['visa_end' => '2026-01-01', 'contract_end' => '']);
        $this->actingAs($member)->get('/visa')->assertSee('म्याद सकियो');
    }

    public function test_yearly_readiness_feeds_the_chart_and_survives_missing_data(): void
    {
        $member = $this->user();
        $this->actingAs($member)->get('/visa')->assertOk()->assertDontSee('तालिकामा हेर्नुहोस्');
        $this->actingAs($member)->put('/visa/readiness', ['year' => 2025, 'income' => 2600, 'kiip' => 2])->assertSessionHasNoErrors();
        $this->actingAs($member)->put('/visa/readiness', ['year' => 2026, 'income' => 3900, 'income_target' => 5200, 'kiip' => 4, 'degree' => 2])->assertSessionHasNoErrors();
        $progress = app(VisaProgress::class);
        $rows = $progress->years(VisaProfile::firstWhere('user_id', $member->id))['rows'];
        $this->assertSame([2025, 2026], array_column($rows, 'year'));
        $this->assertSame(['income' => 75, 'korean' => 80, 'assets' => null, 'degree' => 50], $rows[1]['values']);
        $this->assertSame(3900, VisaProfile::firstWhere('user_id', $member->id)->details['income'], 'this year drives the bars');
        // The chart compares visas: without any visa on the road it asks for one first.
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('पहिले “लक्ष्य सेट” मा')->assertDontSee('तालिकामा हेर्नुहोस्');
        VisaProfile::firstWhere('user_id', $member->id)->update(['visa_code' => 'E-9']);
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('तालिकामा हेर्नुहोस्')->assertSee('3,900 만원');

        // The one-form save older apps use keeps the yearly records.
        $this->actingAs($member)->post('/visa/me', $this->journey())->assertSessionHasNoErrors();
        $this->assertCount(2, VisaProfile::firstWhere('user_id', $member->id)->details['years']);

        $write = $member->createToken('app', ['read', 'write'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($write)->putJson('/api/v1/me/visa/dates', ['visa_end' => '2028-01-01'])->assertOk()->assertJsonPath('data.timeline.goal.code', 'F-5');
        $this->withToken($write)->getJson('/api/v1/me/visa/analytics')->assertOk()->assertJsonPath('data.years.rows.1.year', 2026);
    }

    public function test_official_terms_show_in_both_languages_and_can_be_edited(): void
    {
        $this->get('/visa')->assertOk()->assertSee('आधिकारिक शब्दावली')->assertSee('외국인등록증')->assertSee('체류기간 연장허가');
        $this->get('/visa/E-9')->assertSee('रोजगार करारपत्र (근로계약서)');
        $this->actingAs($this->user('admin'))->post('/admin/visa/targets', ['income' => 0, 'volunteer' => 0, 'kiip' => 5, 'terms' => "सील = 도장\nno korean"])->assertSessionHasNoErrors();
        $this->assertSame([['ne' => 'सील', 'ko' => '도장']], VisaProgress::terms());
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

    public function test_the_survey_saves_answers_scores_them_and_fills_the_profile(): void
    {
        $quiz = VisaQuiz::create(['slug' => 'w-' . uniqid(), 'title' => 'W', 'pass_score' => 40, 'is_active' => true, 'questions' => VisaQuiz::parse(
            "# एक\nउमेर {age:number}\n- 18-29 | 10\n- 30- | 5\n\nKIIP {kiip}\n- तह २ = 2 | 10\n- तह ५ = 5 | 30\n\n# दुई\nसीप {certs:multi}\n- फोर्कलिफ्ट = forklift | 10\n- ड्राइभिङ = drive | 5\n\nसंकाय {faculty:text}\n\nप्रवेश {entry_date:date}"
        )]);
        $this->assertSame($quiz->questions, VisaQuiz::parse($quiz->asText()));
        foreach (["X {a:nope}\n- a | 1\n- b | 2", "X {age:number}\n- abc | 1", "X {f:text}\n- a | 1"] as $bad) {
            $this->assertSame([], VisaQuiz::parse($bad));
        }

        $url = "/visa/test/{$quiz->slug}";
        $this->get($url)->assertOk()->assertSee('चरण 1 / 2')->assertDontSee('name="consent"', false);
        $this->post($url, ['answers' => [1 => '2'], 'consent' => 1])->assertRedirect('/login');
        $member = $this->user();
        $this->actingAs($member)->get("$url/result")->assertRedirect($url);
        $this->actingAs($member)->post($url, ['answers' => [1 => '2']])->assertSessionHasErrors('consent');
        $this->actingAs($member)->post($url, ['answers' => [0 => '500', 1 => '9'], 'consent' => 1])->assertSessionHasErrors(['answers.0', 'answers.1']);
        $answers = [0 => '25', 1 => '2', 2 => ['forklift', 'made-up'], 3 => '<b>व्यवस्थापन</b>', 4 => '2022-08-10'];
        $this->actingAs($member)->post($url, ['answers' => $answers, 'consent' => 1])->assertRedirect("$url/result");

        $d = VisaProfile::firstWhere('user_id', $member->id)->details;
        $this->assertSame([25, 2, ['forklift'], 'व्यवस्थापन', '2022-08-10'], [$d['age'], $d['kiip'], $d['certs'], $d['faculty'], $d['entry_date']]);
        $score = app(\App\Domains\Visa\Services\VisaSurvey::class)->score($quiz, $d['survey'][$quiz->slug]['answers']);
        $this->assertSame([30, 55, 40], [$score['total'], $score['max'], $score['pass']]);
        $this->assertSame([20, 5], array_column($score['next'], 'gain'));
        $this->actingAs($member)->get("$url/result")->assertOk()->assertSee('10 अंक')->assertSee('तह ५');
        $this->actingAs($member)->get($url)->assertOk()->assertSee('forklift');

        // The AI gets question names and points, never the member's words or dates.
        app(\App\Services\SiteSettingsService::class)->merge(['gemini_api_key' => 'test-key']);
        Http::fake(['*generativelanguage*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '<i>भाषा</i> पहिले']]]]]])]);
        $this->actingAs($member)->postJson("$url/explain")->assertOk()->assertJsonPath('text', 'भाषा पहिले');
        Http::assertSent(fn ($r) => str_contains($r->body(), 'KIIP') && !str_contains($r->body(), '2022-08-10') && !str_contains($r->body(), $member->email) && !str_contains($r->body(), 'व्यवस्थापन'));

        $write = $member->createToken('app', ['read', 'write'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($write)->putJson("/api/v1/me/visa/survey/{$quiz->slug}", ['answers' => [1 => '5'], 'consent' => true])->assertOk()->assertJsonPath('data.total', 30);
    }

    public function test_seeded_survey_guide_topic_and_insights(): void
    {
        $this->get('/visa/test/profile')->assertOk()->assertSee('कोरिया र भिसा')->assertSee('지게차운전기능사');
        $this->get('/visa')->assertOk()->assertSee('/topics/visa-guide', false);
        $this->get('/topics/visa-guide')->assertOk()->assertSee('भिसा गाइड')->assertSee('Polls (')->assertSee('प्रोफाइल सर्वे');
        $this->get('/topics/visa-guide?tab=polls')->assertOk();
        $this->actingAs($this->user())->get('/admin/visa/insights')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/admin/visa/insights')->assertOk()->assertSee('No names are shown');

        // Nine people are too few to show; ten are enough.
        $make = fn () => VisaProfile::create(['user_id' => $this->user()->id, 'visa_code' => 'D-8']);
        VisaProfile::where('visa_code', 'D-8')->delete();
        collect(range(1, 9))->each($make);
        $survey = app(\App\Domains\Visa\Services\VisaSurvey::class);
        $this->assertArrayNotHasKey('D-8', $survey->insights()['groups']['अहिलेको भिसा']);
        $make();
        $this->assertSame(10, $survey->insights()['groups']['अहिलेको भिसा']['D-8']);
    }

    public function test_k_point_e74_follows_the_score_table(): void
    {
        $quiz = VisaQuiz::where('slug', 'k-point-e74')->firstOrFail();
        $this->assertStringNotContainsString('{', implode('', array_column($quiz->questions, 'text')), 'every {key} was read as a key');
        $this->assertSame($quiz->questions, VisaQuiz::parse($quiz->asText()));
        $survey = app(\App\Domains\Visa\Services\VisaSurvey::class);
        $yes = ['e74_stay' => 'yes', 'e74_contract' => 'yes', 'e74_company' => 'yes', 'e74_excluded' => 'no'];
        $all = $yes + ['income_avg' => 5000, 'korean_level' => '4', 'age' => 30, 'e74_public' => 'yes', 'e74_employer' => 'yes', 'e74_tenure' => 'yes', 'e74_region' => 'yes', 'e74_cert' => 'yes', 'e74_license' => 'yes'];
        $top = $survey->score($quiz, $all);
        // 300 for the basic items and 150 of bonus points.
        $this->assertSame([450, 450, 200, true], [$top['total'], $top['max'], $top['pass'], $top['passed']]);

        $mid = $survey->score($quiz, $yes + ['income_avg' => 3500, 'korean_level' => '2', 'age' => 41, 'e74_employer' => 'yes', 'e74_license' => 'yes', 'e74_fine' => '3']);
        $this->assertSame([80 + 50 + 10 + 50 + 10 - 20, false], [$mid['total'], $mid['passed']]);

        // Enough points without enough income still fails, as does an excluded person.
        $poor = $survey->score($quiz, ['income_avg' => 2400] + $all);
        $this->assertFalse($poor['passed']);
        $this->assertCount(1, $poor['blocked']);
        $this->assertFalse($survey->score($quiz, ['e74_excluded' => 'yes'] + $all)['passed']);
        $this->assertCount(6, $survey->score($quiz, [])['blocked']);

        $this->get('/visa/test/k-point-e74')->assertOk()->assertSee('점수표')->assertSee('आधिकारिक स्रोतसँग जाँच भएको छैन');
        $this->actingAs($this->user())->post('/visa/test/k-point-e74', ['answers' => [0 => 'no'], 'consent' => 1])->assertRedirect();
        $this->get('/visa/test/k-point-e74/result')->assertOk()->assertSee('पूरा नभएका अनिवार्य शर्त');
    }

    public function test_f27_points_cap_the_bonus_and_stay_hidden_until_checked(): void
    {
        $quiz = VisaQuiz::where('slug', 'f-2-7')->firstOrFail();
        $this->assertFalse((bool) $quiz->is_active);
        $this->get('/visa/test/f-2-7')->assertNotFound();
        $this->assertSame($quiz->questions, VisaQuiz::parse($quiz->asText()));
        $survey = app(\App\Domains\Visa\Services\VisaSurvey::class);
        // The guide's own worked example C: 103 basic points and 47 bonus points counted as 40.
        $c = ['f27_barred' => 'no', 'age' => 52, 'f27_education' => 'd', 'f27_korean' => '5', 'f27_income' => '10000',
            'f27_extra' => ['kiip5'], 'f27_degree_bonus' => 'td', 'f27_service' => '3'];
        $score = $survey->score($quiz, $c);
        $this->assertSame([143, 170, 80, true], [$score['total'], $score['max'], $score['pass'], $score['passed']]);
        // Example B: 41, bachelor in science, TOPIK 3, 55m won, volunteering, one small violation = 81.
        $b = ['f27_barred' => 'no', 'age' => 41, 'f27_education' => 'b2', 'f27_korean' => '3', 'f27_income' => '5000', 'f27_service' => '3', 'f27_immigration' => '1'];
        $this->assertSame(81, $survey->score($quiz, $b)['total']);
        $this->actingAs($this->user('admin'))->get('/visa/test/f-2-7')->assertOk()->assertSee('Preview');
    }

    public function test_the_first_survey_shows_the_charts_at_once(): void
    {
        $quiz = VisaQuiz::where('slug', 'profile')->firstOrFail();
        $at = array_flip(array_column($quiz->questions, 'key'));
        $member = $this->user();
        $answers = [$at['visa_code'] => 'E-9', $at['goal_code'] => 'F-5', $at['next_code'] => 'E-7-4', $at['next_date'] => '2028-03-01',
            $at['visa_start'] => '2024-01-01', $at['visa_end'] => '2029-01-01', $at['contract_start'] => '2024-01-01', $at['contract_end'] => '2028-06-30'];

        $this->actingAs($member)->post('/visa/test/profile', ['answers' => [$at['visa_end'] => '2020-01-01'] + $answers, 'consent' => 1])->assertSessionHasErrors('answers');
        $this->actingAs($member)->post('/visa/test/profile', ['answers' => $answers, 'consent' => 1])->assertRedirect('/visa/test/profile/result');

        $profile = VisaProfile::firstWhere('user_id', $member->id);
        $this->assertSame(['2029-01-01', '2028-06-30', '2028-03'], [$profile->visa_end->format('Y-m-d'), $profile->contract_end->format('Y-m-d'), $profile->details['next_date']]);
        $this->actingAs($member)->get('/visa/test/profile/result')->assertOk()
            ->assertSee('2029-01-01')->assertSee('2028-06-30')->assertSee('भिसा यात्रा')->assertSee('2028-03')->assertSee('id="dlg-dates"', false);
        // A date changed later in a dialog is what the survey shows next time.
        $profile->update(['visa_end' => '2030-02-02']);
        $this->actingAs($member)->get('/visa/test/profile')->assertSee('2030-02-02');
    }

    public function test_the_portfolio_shows_built_in_and_custom_answers_and_can_be_edited(): void
    {
        $quiz = VisaQuiz::where('slug', 'profile')->firstOrFail();
        // An admin adds a question of their own.
        $quiz->update(['questions' => array_merge($quiz->questions, VisaQuiz::parse("मेरो सीप {my_skill:text}"))]);
        $at = array_flip(array_column($quiz->questions, 'key'));
        $member = $this->user();
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('सर्वे भर्नुहोस्')->assertDontSee('मेरो पोर्टफोलियो');

        $this->actingAs($member)->post('/visa/test/profile', ['consent' => 1, 'answers' => [$at['assets'] => '3000', $at['home_deposit'] => '500',
            $at['recommend_local'] => 'yes', $at['cert_national'] => 'वेल्डिङ', $at['volunteer'] => '40', $at['my_skill'] => 'भाँडा पकाउने']])->assertRedirect();
        $e74 = VisaQuiz::where('slug', 'k-point-e74')->firstOrFail();
        $this->actingAs($member)->post('/visa/test/k-point-e74', ['consent' => 1, 'answers' => [array_flip(array_column($e74->questions, 'key'))['e74_license'] => 'yes']])->assertRedirect();

        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('सर्वे सच्याउने')->assertSee('मेरो पोर्टफोलियो')
            ->assertSee('भाँडा पकाउने')->assertSee('पाएको छु')->assertSee('3000')->assertSee('/visa/test/k-point-e74/result', false);
        $this->actingAs($member)->get('/visa/test/profile/result')->assertSee('मेरो पोर्टफोलियो')->assertSee('उत्तर सच्याउने');
        // The form opens with it filled in (the page carries it as an escaped script value).
        $known = app(\App\Domains\Visa\Services\VisaSurvey::class)->known(VisaProfile::firstWhere('user_id', $member->id), $quiz->fresh());
        $this->assertSame('भाँडा पकाउने', $known['my_skill']);
        // Nobody else sees it.
        $this->actingAs($this->user())->get('/visa')->assertDontSee('भाँडा पकाउने');
    }

    public function test_a_wrong_answer_says_why_and_keeps_what_was_typed(): void
    {
        $quiz = VisaQuiz::where('slug', 'profile')->firstOrFail();
        $at = array_flip(array_column($quiz->questions, 'key'));
        $member = $this->user();
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('id="dlg-survey"', false);

        $this->actingAs($member)->postJson('/visa/test/profile', ['consent' => 1, 'answers' => [$at['home_deposit'] => 'धेरै']])
            ->assertStatus(422)->assertJsonFragment(["answers.{$at['home_deposit']}" => ["“{$quiz->questions[$at['home_deposit']]['text']}” को उत्तर मिलेन। 0 देखि 100,000,000 सम्मको पूरा संख्या लेख्नुहोस्।"]]);
        // Commas, Nepali digits and large amounts are accepted.
        $this->actingAs($member)->postJson('/visa/test/profile', ['consent' => 1, 'answers' => [$at['home_deposit'] => '१,०००', $at['assets'] => '50,000,000']])
            ->assertOk()->assertJsonPath('redirect', '/visa/test/profile/result');
        $d = VisaProfile::firstWhere('user_id', $member->id)->details;
        $this->assertSame([1000, 50000000], [$d['home_deposit'], $d['assets']]);

        // Without script, the page comes back filled in.
        $this->actingAs($member)->from('/visa/test/profile')->post('/visa/test/profile', ['consent' => 1, 'answers' => [$at['assets'] => 'abc', $at['age'] => '29']])->assertRedirect('/visa/test/profile')->assertSessionHasInput('answers');
    }

    public function test_the_next_step_is_shown_once_and_time_passing_is_not_readiness(): void
    {
        $member = $this->user();
        $this->actingAs($member)->post('/visa/me', $this->journey())->assertSessionHasNoErrors();
        $profile = VisaProfile::firstWhere('user_id', $member->id);
        $profile->update(['details' => ['next_code' => 'F-2-R', 'next_date' => '2027-07', 'entry_date' => '2022-07-01'] + $profile->details]);
        $ready = function () use ($member) {
            $html = $this->actingAs($member)->get('/visa')->assertOk()->getContent();
            $this->assertSame(1, preg_match('/data-readiness="(\d+)"/', $html, $m));

            return [$m[1], $html];
        };

        [$before, $html] = $ready();
        // No target is set for years in Korea, so it is not called weak.
        $this->assertSame(0, preg_match('/कमजोर<\/span> · कोरियामा/u', $html));
        // One node on the journey line, not a second one for the planned next step.
        $this->assertSame(1, substr_count($html, 'font-bold text-sm text-gray-900 dark:text-white">F-2-R</p>'));
        $this->assertStringContainsString('अर्को कदममा 2027-07, योजनामा 2028-08', $html);

        // A nearer target year moves only the time bar, not the readiness figure.
        $profile->update(['details' => ['goal_date' => '2028-12'] + $profile->details]);
        $this->assertSame($before, $ready()[0]);
    }

    public function test_the_tabs_separate_tests_visas_and_the_guide_articles(): void
    {
        $topic = \App\Domains\Blog\Models\Category::where('slug', 'visa-guide')->firstOrFail();
        $author = $this->user();
        foreach (['published' => 'E-9 बाट E-7-4 जाने तरिका', 'draft' => 'लुकेको मस्यौदा'] as $status => $title) {
            \App\Domains\Blog\Models\Post::forceCreate(['uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $topic->id, 'slug' => 'g-' . $status,
                'title' => $title, 'body' => 'x', 'status' => $status, 'published_at' => now()->subDay()]);
        }

        // Visitors get the three tabs that need no account, with the article shown at once.
        $this->get('/visa')->assertOk()->assertSee('id="panel-tests"', false)->assertSee('id="panel-types"', false)
            ->assertSee('E-9 बाट E-7-4 जाने तरिका')->assertDontSee('लुकेको मस्यौदा')->assertDontSee('id="panel-journey"', false);

        $this->actingAs($author)->post('/visa/me', $this->journey())->assertSessionHasNoErrors();
        $html = $this->actingAs($author)->get('/visa')->assertOk()->assertSee('id="panel-journey"', false)->assertSee('यात्रा नक्सा')->getContent();
        // The profile survey is not listed among the point tests.
        $tests = Str::between($html, 'id="panel-tests"', 'id="panel-types"');
        $this->assertStringContainsString('href="/visa/test/k-point-e74"', $tests);
        $this->assertStringContainsString('अंक परीक्षण होइन', $tests);
        $this->assertSame(0, preg_match('~href="/visa/test/profile(/result)?" class="[^"]*min-h-\[10rem\]~', $tests));
    }

    public function test_progress_is_compared_visa_by_visa(): void
    {
        $member = $this->user();
        $this->actingAs($member)->post('/visa/me', $this->journey())->assertSessionHasNoErrors();
        $progress = app(VisaProgress::class);
        $profile = fn () => VisaProfile::firstWhere('user_id', $member->id);
        $visas = fn () => collect($progress->byVisa($profile()))->keyBy('code');
        // One entry per visa on the road, not one per year.
        $this->assertSame(['E-9', 'E-7-4', 'F-2-R', 'F-5'], $visas()->keys()->all());
        $this->assertSame([3, 'now', 3600], [$visas()['E-9']['spent'], $visas()['E-7-4']['state'], $visas()['E-7-4']['income']]);

        $this->actingAs($member)->put('/visa/progress', ['rows' => ['E-9' => ['income' => 2400, 'kiip' => 1], 'E-7-4' => ['income' => 3700, 'kiip' => 3], 'F-5' => ['income' => 5200], 'X-1' => ['income' => 1]]])
            ->assertSessionHasNoErrors();
        $details = $profile()->details;
        $this->assertSame(['E-9', 'E-7-4', 'F-5'], array_keys($details['visas']));
        $this->assertSame(3700, $details['income'], "the current visa's figure drives the bars, the plan does not");
        $this->assertSame([2400, true], [$visas()['E-9']['income'], $visas()['F-5']['future']]);
        $this->actingAs($member)->get('/visa')->assertOk()->assertSee('भिसा अनुसार प्रगति')->assertSee('name="rows[F-2-R][income]"', false)->assertSee('2,400 만원')->assertSee('E-9 देखि अहिलेसम्म +1,300');

        // An emptied box removes the figure; other visas stay.
        $this->actingAs($member)->put('/visa/progress', ['rows' => ['E-9' => ['income' => '', 'kiip' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['E-7-4', 'F-5'], array_keys($profile()->details['visas']));
        $this->actingAs($member)->put('/visa/progress', ['rows' => ['E-9' => ['kiip' => 9]]])->assertSessionHasErrorsIn('progress');

        $write = $member->createToken('app', ['read', 'write'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($write)->putJson('/api/v1/me/visa/progress', ['rows' => ['F-2-R' => ['income' => 4400]]])->assertOk();
        $this->assertSame(4400, $profile()->details['visas']['F-2-R']['income']);
    }
}
