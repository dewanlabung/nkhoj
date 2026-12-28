<?php

namespace Tests\Feature;

use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use App\Services\ThumbnailGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ThumbnailStudioTest extends TestCase
{
    use DatabaseTransactions;

    private array $settingsBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsBefore = app(SiteSettingsService::class)->get();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        app(SiteSettingsService::class)->save($this->settingsBefore);
        parent::tearDown();
    }

    private function user(string $role = 'admin'): User
    {
        $n = Str::lower(Str::random(8));

        return User::forceCreate(['uuid' => Str::uuid(), 'name' => "U $n", 'username' => "u$n", 'email' => "u$n@example.com",
            'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    private function configure(int $limit = 2): void
    {
        app(SiteSettingsService::class)->save(['gemini_api_key' => 'test-key', 'ai_thumbnail_daily_limit' => $limit] + $this->settingsBefore);
    }

    private function fakeGemini(): void
    {
        $png = base64_encode(UploadedFile::fake()->image('a.png', 800, 800)->get());
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => $png]]]]]]])]);
    }

    public function test_ai_background_is_for_staff_and_keeps_to_the_daily_limit(): void
    {
        $this->configure(2);
        $this->fakeGemini();
        $ask = ['title' => 'नयाँ भिसा नियम', 'label' => 'Visa'];

        $this->actingAs($this->user('author'))->postJson('/thumbnails/ai-background', $ask)->assertStatus(403);
        Http::assertNothingSent();

        $admin = $this->user();
        $image = $this->actingAs($admin)->postJson('/thumbnails/ai-background', $ask)->assertOk()->assertJsonPath('left', 1)->json('image');
        $this->assertStringStartsWith('data:image/jpeg;base64,', $image);
        $size = getimagesizefromstring(base64_decode(Str::after($image, ',')));
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'test-key') && !str_contains($request->url(), 'test-key'));

        $this->actingAs($admin)->postJson('/thumbnails/ai-background', $ask)->assertOk();
        $this->actingAs($admin)->postJson('/thumbnails/ai-background', $ask)->assertStatus(429);
        Http::assertSentCount(2);
    }

    public function test_a_failed_picture_does_not_use_up_the_limit(): void
    {
        $this->configure(1);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->pushStatus(500)->pushStatus(500)]);
        $admin = $this->user();

        $this->actingAs($admin)->postJson('/thumbnails/ai-background', ['title' => 'A'])->assertStatus(502);
        $this->actingAs($admin)->postJson('/thumbnails/ai-background', ['title' => 'A'])->assertStatus(502);
    }

    public function test_uploaded_thumbnail_on_a_new_post_is_saved_and_resized(): void
    {
        $title = 'Studio post ' . Str::random(6);
        $topic = \App\Models\Blog\Category::query()->value('id')
            ?? \App\Models\Blog\Category::forceCreate(['name_en' => 'Studio', 'name_np' => 'Studio', 'slug' => 'studio-' . Str::random(6)])->id;
        $this->actingAs($this->user())->post('/posts', [
            'category_id' => $topic, 'title' => $title, 'body' => 'Hello', 'status' => 'published', 'visibility' => 'public',
            'thumbnail_url' => 'blob:https://example.com/123', 'thumbnail' => UploadedFile::fake()->image('t.jpg', 2400, 1260),
        ])->assertSessionHasNoErrors();

        $saved = \App\Models\Blog\Post::where('title', $title)->value('thumbnail_url');
        $this->assertMatchesRegularExpression('#^/uploads/posts/.+\.webp$#', (string) $saved);
        $this->assertSame(1200, getimagesize(public_path(ltrim($saved, '/')))[0]);
        @unlink(public_path(ltrim($saved, '/')));
    }

    public function test_automatic_thumbnails_leave_out_letters_they_cannot_draw(): void
    {
        $generator = app(ThumbnailGenerator::class);

        $this->assertTrue($generator->canDraw('Visa rules 2026: what’s new? Привет'));
        $this->assertFalse($generator->canDraw('नयाँ भिसा नियम'));
        $this->assertFalse($generator->canDraw('EPS 고용허가제'));
    }
}
