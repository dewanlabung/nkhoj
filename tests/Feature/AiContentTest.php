<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\AiPostTopic;
use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiContentTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);
    }

    private function reader(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'reader',
        ]);
    }

    public function test_admin_can_change_a_topics_language(): void
    {
        $admin = $this->admin();
        $topic = AiPostTopic::create(['keyword' => 'Test topic', 'language' => 'both', 'frequency' => 'daily', 'is_active' => true]);

        $this->actingAs($admin)
            ->post("/admin/ai-content/topics/{$topic->id}/language", ['language' => 'ne'])
            ->assertRedirect();

        $this->assertSame('ne', $topic->fresh()->language);
    }

    public function test_language_update_rejects_an_invalid_value(): void
    {
        $admin = $this->admin();
        $topic = AiPostTopic::create(['keyword' => 'Test topic', 'language' => 'both', 'frequency' => 'daily', 'is_active' => true]);

        $this->actingAs($admin)
            ->post("/admin/ai-content/topics/{$topic->id}/language", ['language' => 'fr'])
            ->assertSessionHasErrors('language');

        $this->assertSame('both', $topic->fresh()->language);
    }

    public function test_switch_all_to_nepali_updates_every_non_nepali_topic(): void
    {
        $admin = $this->admin();
        $both = AiPostTopic::create(['keyword' => 'A', 'language' => 'both', 'frequency' => 'daily', 'is_active' => true]);
        $en   = AiPostTopic::create(['keyword' => 'B', 'language' => 'en', 'frequency' => 'daily', 'is_active' => true]);
        $ne   = AiPostTopic::create(['keyword' => 'C', 'language' => 'ne', 'frequency' => 'daily', 'is_active' => true]);

        $this->actingAs($admin)
            ->post('/admin/ai-content/topics/switch-to-nepali')
            ->assertRedirect('/admin/ai-content?tab=posts');

        $this->assertSame('ne', $both->fresh()->language);
        $this->assertSame('ne', $en->fresh()->language);
        $this->assertSame('ne', $ne->fresh()->language);
    }

    public function test_non_admin_cannot_change_topic_language_or_bulk_switch(): void
    {
        $reader = $this->reader();
        $topic = AiPostTopic::create(['keyword' => 'Test topic', 'language' => 'both', 'frequency' => 'daily', 'is_active' => true]);

        $this->actingAs($reader)->post("/admin/ai-content/topics/{$topic->id}/language", ['language' => 'ne'])->assertForbidden();
        $this->actingAs($reader)->post('/admin/ai-content/topics/switch-to-nepali')->assertForbidden();
        $this->assertSame('both', $topic->fresh()->language);
    }

    public function test_post_show_page_renders_faqpage_schema_and_visible_faq_when_present(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'faq-cat', 'name_en' => 'FAQ Cat', 'sort_order' => 1, 'is_active' => true]);
        $post = Post::create([
            'uuid' => (string) Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'slug' => 'faq-post', 'title' => 'A post with FAQs',
            'excerpt' => 'excerpt', 'status' => 'published', 'post_format' => 'article', 'published_at' => now(),
            'article_faq' => [['q' => 'What is this?', 'a' => 'A test answer.']],
        ]);

        $response = $this->get('/posts/' . $post->slug);
        $response->assertOk();
        $response->assertSee('FAQPage', false);
        $response->assertSee('What is this?');
        $response->assertSee('A test answer.');
    }

    public function test_post_without_faq_does_not_render_faqpage_schema(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'no-faq-cat', 'name_en' => 'No FAQ', 'sort_order' => 1, 'is_active' => true]);
        $post = Post::create([
            'uuid' => (string) Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'slug' => 'no-faq-post', 'title' => 'A post without FAQs',
            'excerpt' => 'excerpt', 'status' => 'published', 'post_format' => 'article', 'published_at' => now(),
        ]);

        $response = $this->get('/posts/' . $post->slug);
        $response->assertOk();
        $response->assertDontSee('FAQPage', false);
    }
}
