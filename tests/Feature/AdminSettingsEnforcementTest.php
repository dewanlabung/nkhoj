<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\Captcha;
use App\Services\PostApproval;
use App\Services\SecurityRules;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The switches on the admin settings pages change what the site does. */
class AdminSettingsEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $name = Str::random(8);

        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('right-password-1'), 'role' => 'author',
        ]);
    }

    private function settings(array $data): void
    {
        $this->mock(SiteSettingsService::class)->shouldReceive('get')->andReturn($data);
    }

    public function test_password_rules_follow_the_security_page(): void
    {
        $this->settings(['security' => ['min_password_length' => 12, 'password_complexity' => true]]);
        $check = fn (string $p) => Validator::make(['p' => $p], ['p' => SecurityRules::password()])->passes();

        $this->assertFalse($check('Ab1!short'));
        $this->assertFalse($check('longbutplainword'));
        $this->assertTrue($check('long-enough-1!'));
    }

    public function test_failed_sign_ins_lock_after_the_saved_limit(): void
    {
        $this->settings(['security' => ['max_login_attempts' => 2, 'lockout_time' => 3]]);
        $request = Request::create('/login', 'POST', ['email' => 'a@example.com']);

        SecurityRules::signInFailed($request);
        $this->assertNull(SecurityRules::lockoutMessage($request));
        SecurityRules::signInFailed($request);
        $this->assertStringContainsString('3 minute', SecurityRules::lockoutMessage($request));
        SecurityRules::signInSucceeded($request);
        $this->assertNull(SecurityRules::lockoutMessage($request));
    }

    public function test_captcha_blocks_a_missing_or_wrong_answer_only_when_on(): void
    {
        $request = fn (array $in = []) => Request::create('/contact', 'POST', $in);
        $this->settings([]);
        Captcha::check($request());

        $this->settings(['captcha' => ['enabled' => true, 'site_key' => 'k', 'secret' => 's']]);
        Http::fake(['*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        foreach ([[], ['cf-turnstile-response' => 'bad']] as $input) {
            try {
                Captcha::check($request($input));
                $this->fail('The captcha let it through.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('captcha', $e->errors());
            }
        }
        Captcha::check($request(['cf-turnstile-response' => 'good']));
    }

    public function test_approval_switches_hold_members_but_not_staff(): void
    {
        $member = \Mockery::mock(\App\Models\UserEngagement\User::class)->makePartial();
        $member->shouldReceive('isAdmin', 'isEditor')->andReturn(false);
        $admin = \Mockery::mock(\App\Models\UserEngagement\User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $live = (object) ['status' => 'published', 'published_at' => now()];

        $this->settings(['require_post_approval' => true]);
        $this->assertTrue(PostApproval::mustHold($member, 'published'));
        $this->assertFalse(PostApproval::mustHold($member, 'draft'));
        $this->assertFalse(PostApproval::mustHold($member, 'published', $live));
        $this->assertFalse(PostApproval::mustHold($admin, 'published'));

        $this->settings(['require_approval_edited' => true]);
        $this->assertTrue(PostApproval::mustHold($member, 'published', $live));
        $this->assertFalse(PostApproval::mustHold($member, 'published'));
    }

    public function test_guest_comment_switch_on_the_real_page(): void
    {
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);
        $post = Post::create([
            'uuid' => Str::uuid(),
            'author_id' => $this->user()->id, 'category_id' => $category, 'slug' => 'guest-switch-' . uniqid(),
            'title' => 'Guest switch', 'body' => [['type' => 'paragraph', 'content' => 'x']],
            'status' => 'published', 'published_at' => now(),
        ]);

        $post->comments()->create(['body' => 'पहिलेको', 'guest_name' => 'क', 'is_approved' => true]);

        $this->settings(['allow_guest_comments' => false]);
        $this->get("/posts/{$post->slug}")->assertOk()->assertDontSee('@click="submitComment', false);
        $this->postJson("/posts/{$post->slug}/comments", ['body' => 'spam'])->assertStatus(403);
        $this->assertSame(1, $post->comments()->count());

        $this->settings(['allow_guest_comments' => true]);
        $this->postJson("/posts/{$post->slug}/comments", ['body' => 'नमस्ते'])->assertOk()->assertJsonPath('held', true);
        $this->assertFalse((bool) $post->comments()->where('body', 'नमस्ते')->first()->is_approved);
    }

    public function test_web_sign_in_locks_and_analytics_obeys_its_switch(): void
    {
        $this->settings(['security' => ['max_login_attempts' => 2], 'ga_enabled' => false, 'ga_id' => 'G-TEST123']);
        $user = $this->user();

        $this->get('/login')->assertOk()->assertDontSee('G-TEST123', false);
        foreach (range(1, 2) as $try) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'right-password-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_register_form_shows_and_enforces_the_captcha(): void
    {
        $this->settings(['captcha' => ['enabled' => true, 'site_key' => 'site-key-1', 'secret' => 's']]);

        $this->get('/register')->assertOk()->assertSee('cf-turnstile', false)->assertSee('site-key-1', false);
        $this->post('/register', ['name' => 'A', 'email' => 'bot@example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'])
            ->assertSessionHasErrors('captcha');
        $this->assertSame(0, User::where('email', 'bot@example.com')->count());
    }

    public function test_a_members_post_waits_for_approval_from_the_app_and_the_website(): void
    {
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);
        $this->settings(['require_post_approval' => true]);
        $member = $this->user();

        \Laravel\Sanctum\Sanctum::actingAs($member, ['read', 'write']);
        $this->postJson('/api/v1/posts', ['title' => 'From app', 'body' => 'text', 'category_id' => $category])->assertStatus(201);

        $this->actingAs($member, 'web')->post('/posts', ['title' => 'From web', 'status' => 'published', 'category_id' => $category, 'body' => 'text'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['draft', 'draft'], Post::where('author_id', $member->id)->pluck('status')->all());
    }

    private function article(array $extra = []): Post
    {
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);

        return Post::create($extra + [
            'uuid' => Str::uuid(), 'author_id' => $this->user()->id, 'category_id' => $category, 'slug' => 's-' . Str::random(8),
            'title' => 'Settings post', 'body' => [['type' => 'paragraph', 'content' => 'words']],
            'status' => 'published', 'published_at' => now(), 'view_count' => 4321,
        ]);
    }

    public function test_analytics_adsense_and_favicon_reach_the_page(): void
    {
        $this->settings(['ga_id' => 'G-TEST123', 'adsense_id' => 'ca-pub-1234567890123456', 'favicon_url' => '/brand/f.png']);

        $this->get('/login')->assertOk()->assertSee('G-TEST123', false)
            ->assertSee('client=ca-pub-1234567890123456', false)->assertSee('/brand/f.png', false);
    }

    public function test_comment_and_reaction_switches(): void
    {
        $post = $this->article();
        $this->settings(['comment_system' => false, 'emoji_reactions' => false]);

        $this->get("/posts/{$post->slug}")->assertOk()->assertDontSee('id="comments"', false)->assertDontSee("fetch('/react/", false);
        $this->postJson("/posts/{$post->slug}/comments", ['body' => 'x'])->assertStatus(403);
        $this->postJson("/react/{$post->id}", ['emoji' => 'heart'])->assertStatus(403);
    }

    public function test_comment_approval_holds_members(): void
    {
        $post = $this->article();
        $this->settings(['comment_approval' => true]);

        $this->actingAs($this->user())->postJson("/posts/{$post->slug}/comments", ['body' => 'x'])->assertOk()->assertJsonPath('held', true);
    }

    public function test_author_date_and_view_switches(): void
    {
        $post = $this->article();
        $this->settings(['show_post_view_count' => false]);

        $this->get("/posts/{$post->slug}")->assertOk()->assertDontSee('4,321 views');
    }

    public function test_link_rule_and_breaking_news(): void
    {
        $this->settings(['security' => ['post_links' => 'nofollow'], 'show_breaking_news' => false]);

        $this->assertStringContainsString('rel="nofollow ugc"', \App\Services\SiteOption::postLinks('<a href="https://x.test">x</a>'));
        $widget = new \App\Models\Core\Widget(['type' => 'breaking_ticker', 'title' => 't', 'config' => []]);
        $this->assertStringNotContainsString('ticker-track', view('partials._widget', ['widget' => $widget, 'data' => []])->render());
    }

    public function test_feed_and_sitemap_follow_their_settings(): void
    {
        $this->article();
        $this->settings(['google_news_enabled' => true, 'google_news_publication_name' => 'My Paper', 'google_news_rss_content' => 'full', 'sitemap_priority' => 'none']);

        $this->get('/feed.xml')->assertOk()->assertSee('<title>My Paper</title>', false)->assertSee('<content:encoded>', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('<priority>', false)->assertSee('<changefreq>', false);
    }

    public function test_a_switched_off_post_format_is_refused(): void
    {
        $this->settings(['formats_enabled' => ['gallery' => false]]);
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);

        $this->actingAs($this->user())->post('/posts', ['title' => 'g', 'status' => 'published', 'post_format' => 'gallery', 'category_id' => $category])
            ->assertSessionHasErrors('post_format');
    }

    public function test_uploaded_logos_show_in_the_header(): void
    {
        $this->settings(['logo_light_url' => '/brand/light.png', 'logo_dark_url' => '/brand/dark.png',
            'logo_compact_light_url' => '/brand/small-light.png', 'logo_compact_dark_url' => '/brand/small-dark.png']);

        $page = $this->get('/login')->assertOk();
        foreach (['light', 'dark', 'small-light', 'small-dark'] as $logo) {
            $page->assertSee("/brand/{$logo}.png", false);
        }
    }

    public function test_linkedin_shows_in_the_follow_widget(): void
    {
        $this->settings([]);
        $widget = new \App\Models\Core\Widget(['type' => 'follow_us', 'title' => 'Follow', 'config' => []]);
        $html = view('partials._widget', ['widget' => $widget, 'data' => ['settings' => ['social_linkedin' => 'https://linkedin.example/nkhoj']]])->render();

        $this->assertStringContainsString('https://linkedin.example/nkhoj', $html);
    }

    public function test_homepage_sections_can_be_switched_off(): void
    {
        $this->article(['title' => 'Only story here']);
        $this->settings(['show_featured_section' => false, 'show_latest_posts' => false,
            'homepage_sections' => [['key' => 'hero_strip', 'enabled' => true], ['key' => 'posts_feed', 'enabled' => true]]]);

        $this->get('/')->assertOk()->assertViewHas('heroStrip')->assertDontSee('id="home-feed"', false)
            ->assertDontSee('Magazine top: one large story', false);
        $main = \Illuminate\Support\Str::between($this->get('/')->getContent(), 'id="home-main"', 'id="home-sidebar"');
        $this->assertStringNotContainsString('Only story here', $main);
    }

    public function test_author_and_date_can_be_hidden(): void
    {
        $post = $this->article();
        $this->settings(['show_post_author' => false, 'show_post_date' => false]);

        $this->get("/posts/{$post->slug}")->assertOk()
            ->assertDontSee('class="text-sm font-semibold text-gray-800 hover:text-brand-600">' . $post->author->name, false)
            ->assertDontSee('<p class="text-xs text-gray-400">' . $post->published_at->format('d M Y'), false);
    }

    public function test_post_limits(): void
    {
        $post = $this->article();
        foreach (range(1, 6) as $n) {
            $this->article();
        }
        $this->settings(['related_posts_limit' => 2]);
        $this->assertCount(2, $this->get("/posts/{$post->slug}")->assertOk()->viewData('related'));

        $tag = \App\Models\Blog\Tag::create(['name_en' => 'limits', 'slug' => 'limits']);
        Post::all()->each(fn ($p) => $p->tags()->attach($tag->id));
        // The classic tag page is only used when hashtag pages don't replace it.
        $this->settings(['posts_per_page' => 4, 'hashtags' => ['replace_tag_page' => false]]);
        $this->assertSame(4, $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class)->get('/tag/limits')->assertOk()->viewData('posts')->perPage());
    }

    public function test_image_size_limit_and_feed_limit(): void
    {
        $this->article();
        $this->article();
        $this->settings(['max_image_size' => 1, 'google_news_enabled' => true, 'google_news_feed_limit' => 1]);

        $this->actingAs($this->user())->postJson('/user/media/upload', ['file' => \Illuminate\Http\UploadedFile::fake()->image('big.jpg')->size(2000)])
            ->assertStatus(422);
        $this->assertSame(1, substr_count($this->get('/feed.xml')->getContent(), '<item>'));
    }

    public function test_the_unused_cron_token_card_is_gone(): void
    {
        $this->settings([]);
        $admin = $this->user();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertDontSee('Cron Job Token')->assertSee('/admin/tools/cronjob', false);
    }

    public function test_contact_mail_falls_back_to_the_general_address(): void
    {
        config(['mail.default' => 'array']);
        $this->settings(['contact_email' => 'hello@nkhoj.example', 'email' => ['contact_forward' => true]]);

        $this->post('/contact', ['name' => 'A', 'email' => 'a@example.com', 'body' => 'Hi'])->assertSessionHasNoErrors();
        $this->app->terminate();

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertSame('hello@nkhoj.example', $sent[0]->getOriginalMessage()->getTo()[0]->getAddress());
    }
}
