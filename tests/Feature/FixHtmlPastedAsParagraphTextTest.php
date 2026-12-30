<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Covers the 2027_01_20 repair migration for posts already broken before the textToBlocks() fix. */
class FixHtmlPastedAsParagraphTextTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2027_01_20_000000_fix_html_pasted_as_paragraph_text.php');
    }

    private function postWithRawBlocks(array $blocks, string $status = 'draft'): Post
    {
        $author = User::create([
            'uuid' => Str::uuid(), 'name' => Str::random(8), 'username' => Str::random(8),
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);
        $topic = Category::create(['slug' => 'fix-test-' . Str::random(6), 'name_en' => 'Fix test', 'is_active' => true]);

        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $topic->id,
            'slug' => 'fix-test-' . Str::random(8), 'title' => 'Broken post', 'status' => $status,
            'post_format' => 'article', 'body' => $blocks,
        ]);

        // Bypass the array cast so the row holds exactly the naive per-line encoding the old
        // textToBlocks() produced, not whatever the current (already-fixed) code would write.
        DB::table('posts')->where('id', $post->id)->update(['body' => json_encode($blocks)]);

        return $post->fresh();
    }

    public function test_draft_and_published_posts_with_html_as_text_paragraphs_are_consolidated(): void
    {
        $broken = [
            ['type' => 'paragraph', 'content' => '<h2>Heading</h2>'],
            ['type' => 'paragraph', 'content' => '<p>First line.</p>'],
            ['type' => 'paragraph', 'content' => '<ol><li>One</li><li>Two</li></ol>'],
        ];
        $draft = $this->postWithRawBlocks($broken, 'draft');
        $published = $this->postWithRawBlocks($broken, 'published');

        $this->migration()->up();

        foreach ([$draft, $published] as $post) {
            $fixed = $post->fresh();
            $this->assertSame('html', $fixed->body[0]['type']);
            $this->assertStringContainsString('<h2>Heading</h2>', $fixed->body[0]['content']);
            $this->assertStringContainsString('<ol><li>One</li><li>Two</li></ol>', $fixed->body[0]['content']);
        }
    }

    public function test_normal_paragraph_posts_are_left_untouched(): void
    {
        $normal = $this->postWithRawBlocks([
            ['type' => 'paragraph', 'content' => 'Just a plain sentence.'],
            ['type' => 'paragraph', 'content' => 'Another plain sentence.'],
        ]);

        $this->migration()->up();

        $fresh = $normal->fresh();
        $this->assertSame('paragraph', $fresh->body[0]['type']);
        $this->assertSame('Just a plain sentence.', $fresh->body[0]['content']);
    }

    public function test_script_tags_are_stripped_during_repair(): void
    {
        $broken = [
            ['type' => 'paragraph', 'content' => '<h2>Title</h2>'],
            ['type' => 'paragraph', 'content' => '<script>alert(1)</script>'],
        ];
        $post = $this->postWithRawBlocks($broken);

        $this->migration()->up();

        $this->assertStringNotContainsString('<script>', $post->fresh()->body[0]['content']);
    }
}
