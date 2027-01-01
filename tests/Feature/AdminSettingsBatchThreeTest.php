<?php

namespace Tests\Feature;

use App\Domains\QnA\Models\Question;
use App\Domains\Recipes\Models\Recipe;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\PostApproval;
use App\Services\SiteSettingsService;
use App\Services\UploadRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminSettingsBatchThreeTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $settings): void
    {
        $this->mock(SiteSettingsService::class, function ($m) use ($settings) {
            $m->shouldReceive('get')->andReturn($settings);
            $m->shouldIgnoreMissing();
        });
    }

    private function user(string $role = 'author'): User
    {
        $name = 'u' . uniqid();

        return User::create([
            'name' => $name, 'username' => $name, 'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'email' => "$name@example.com", 'password' => bcrypt('right-password-1'), 'role' => $role,
        ]);
    }

    private function refused(UploadedFile $file): bool
    {
        try {
            UploadRules::checkLibraryFile($file);
        } catch (ValidationException) {
            return true;
        }

        return false;
    }

    public function test_the_media_library_refuses_runnable_unlisted_and_oversized_files(): void
    {
        $this->settings([]);
        foreach (['shell.php', 'page.html', 'x.svg', '.htaccess', 'noending'] as $name) {
            $this->assertTrue($this->refused(UploadedFile::fake()->create($name, 1)), $name);
        }
        $this->assertFalse($this->refused(UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')));

        $this->settings(['allowed_extensions' => 'jpg, .pdf', 'max_file_size' => 1]);
        $this->assertTrue($this->refused(UploadedFile::fake()->create('a.docx', 10)));
        $this->assertTrue($this->refused(UploadedFile::fake()->create('big.pdf', 2000, 'application/pdf')));
        $this->assertFalse($this->refused(UploadedFile::fake()->create('ok.pdf', 100, 'application/pdf')));
    }

    public function test_an_admin_upload_of_a_script_is_rejected_by_the_route(): void
    {
        $this->settings([]);

        $this->actingAs($this->user('admin'))->post('/admin/media/upload', ['files' => [UploadedFile::fake()->create('nkhoj-test-shell.php', 1)]])
            ->assertSessionHasErrors('files');
        $this->assertSame([], glob(public_path('uploads/*nkhoj-test-shell*')));
    }

    public function test_saved_picture_format_and_size_limit(): void
    {
        $saver = new class {
            use \App\Traits\SavesOptimizedThumbnail;
            public function save(UploadedFile $f): string { return $this->saveOptimizedThumbnail($f, 'nkhoj-test'); }
        };

        foreach ([['webp', 'photo.jpg', 'webp'], ['jpg', 'photo.png', 'jpg'], ['png', 'photo.jpg', 'png'], ['original', 'photo.png', 'png']] as [$format, $name, $ending]) {
            $this->settings(['image_format' => $format]);
            $this->assertStringEndsWith(".$ending", $saver->save(UploadedFile::fake()->image($name, 20, 20)));
        }
        \Illuminate\Support\Facades\File::deleteDirectory(public_path('uploads/nkhoj-test'));

        $this->settings(['max_image_size' => 1]);
        $this->expectException(ValidationException::class);
        $saver->save(UploadedFile::fake()->image('huge.jpg')->size(2000));
    }

    public function test_home_and_search_titles_use_saved_templates_only(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        $this->settings([]);
        $this->get('/')->assertOk()->assertSee('nkhoj — नेपाली समाचार', false);

        $this->settings(['seo_title_home' => 'My Home | {site_name}', 'seo_title_search' => 'Find {query}', 'seo_desc_search' => 'Results about {query}', 'site_name' => 'Paper']);
        $this->get('/')->assertOk()->assertSee('My Home | Paper', false);
        $this->get('/search?q=visa')->assertOk()->assertSee('Find visa', false)->assertSee('Results about visa', false);
    }

    public function test_questions_and_recipes_wait_when_approval_is_on(): void
    {
        $this->settings(['require_post_approval' => true]);
        $member = $this->user();

        $this->actingAs($member)->post('/ask-question', ['title' => 'How do I renew the card here?', 'content' => 'I need to know the steps for renewal, please.', 'agree' => '1'])
            ->assertRedirect('/questions');
        $question = Question::firstOrFail();
        $this->assertSame('pending', $question->status);
        $this->actingAs($this->user())->get("/questions/{$question->slug}")->assertNotFound();
        $this->assertStringNotContainsString($question->slug, $this->get('/search?q=renew&type=questions')->getContent());

        $this->assertTrue(PostApproval::holdsNew($member));
        $this->assertFalse(PostApproval::holdsNew($this->user('editor')));
    }

    public function test_saved_ad_zones_and_widget_places_show_on_the_site(): void
    {
        $this->settings([]);
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        foreach (['header', 'sidebar', 'footer', 'in_content', 'after_post'] as $position) {
            \App\Models\Configuration\AdZone::create(['name' => $position, 'position' => $position, 'code' => "<b>ad-$position</b>", 'is_active' => true]);
        }
        \App\Models\Configuration\AdZone::create(['name' => 'off', 'position' => 'header', 'code' => '<b>ad-off</b>', 'is_active' => false]);
        foreach (['footer', 'latest_posts', 'category_page'] as $position) {
            \App\Models\Core\Widget::create(['type' => 'custom_html', 'title' => $position, 'where_to_display' => $position,
                'display_order' => 0, 'is_active' => true, 'config' => ['html' => "<i>widget-$position</i>"]]);
        }
        $category = \Illuminate\Support\Facades\DB::table('categories')->insertGetId(['name_en' => 'News', 'slug' => 'news-' . uniqid()]);
        $post = Post::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'A story', 'body' => 'Text',
            'author_id' => $this->user()->id, 'category_id' => $category, 'slug' => 'story-' . uniqid(),
            'status' => 'published', 'published_at' => now()->subMinute(), 'audience' => 'public',
        ]);

        $page = $this->get("/posts/{$post->slug}")->assertOk()->assertDontSee('ad-off', false)->assertSee('widget-footer', false);
        foreach (['header', 'sidebar', 'footer', 'in_content', 'after_post'] as $position) {
            $page->assertSee("ad-$position", false);
        }
        $this->get('/')->assertOk()->assertSee('widget-latest_posts', false);

        \App\Domains\Blog\Models\Category::create(['name_en' => 'Visa help', 'slug' => 'visa-help-test', 'is_enabled' => true]);
        $this->get('/topics/visa-help-test')->assertOk()->assertSee('widget-category_page', false);
    }
}
