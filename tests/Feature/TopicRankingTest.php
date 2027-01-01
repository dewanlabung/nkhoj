<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TopicRankingTest extends TestCase
{
    use DatabaseTransactions;

    private function topic(string $name, int $order): Category
    {
        return Category::forceCreate(['name_en' => $name, 'slug' => Str::slug($name), 'sort_order' => $order, 'is_active' => true]);
    }

    private function article(Category $topic, int $views, int $daysAgo, string $status = 'published'): void
    {
        static $author;
        $author = User::forceCreate(['uuid' => Str::uuid(), 'name' => 'a', 'username' => 'a' . Str::random(8),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => 'author']);
        DB::table('posts')->insert(['uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $topic->id, 'title' => 't', 'slug' => Str::random(20),
            'body' => '[]', 'status' => $status, 'audience' => 'public', 'view_count' => $views, 'published_at' => now()->subDays($daysAgo), 'created_at' => now()->subDays($daysAgo), 'updated_at' => now()]);
    }

    private function labels(array $config): array
    {
        Cache::flush();

        return array_column((new Widget(['type' => 'category_grid', 'config' => ['tile_source' => 'topics'] + $config]))->resolveCategoryGridTiles(), 'label');
    }

    public function test_popular_fresh_topics_lead_and_empty_ones_drop_out(): void
    {
        // Ignore whatever the seeders added.
        DB::table('categories')->update(['is_active' => false]);
        DB::table('posts')->update(['category_id' => null]);
        DB::table('questions')->update(['category_id' => null]);
        DB::table('recipes')->update(['category_id' => null]);
        DB::table('events')->update(['category_id' => null]);

        $empty = $this->topic('Empty first', 1);
        $drafts = $this->topic('Only drafts', 2);
        $stale = $this->topic('Old hit', 3);
        $quiet = $this->topic('Quiet', 4);
        $hot = $this->topic('Hot', 5);
        $this->article($drafts, 500, 1, 'draft');
        $this->article($stale, 200, 120);
        $this->article($quiet, 1, 1);
        $this->article($hot, 100, 1);

        $this->assertSame(['Hot', 'Quiet', 'Old hit'], $this->labels(['sort_mode' => 'trending']));
        $this->assertSame(['Hot', 'Quiet'], $this->labels(['sort_mode' => 'trending', 'limit' => 2]));
        // Manual order is left as the admin set it.
        $this->assertSame('Empty first', $this->labels(['sort_mode' => 'manual'])[0]);

        // A rotating place keeps the leader and gives the last place to one of the others.
        $rotated = $this->labels(['sort_mode' => 'trending', 'limit' => 2, 'discover' => 1]);
        $this->assertSame('Hot', $rotated[0]);
        $this->assertContains($rotated[1], ['Quiet', 'Old hit']);

        // Readers commenting on the old post lift its topic past the others, and it is marked.
        $old = Post::where('category_id', $stale->id)->firstOrFail();
        for ($i = 0; $i < 40; $i++) {
            DB::table('comments')->insert(['post_id' => $old->id, 'body' => 'c', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertSame('Old hit', $this->labels(['sort_mode' => 'trending'])[0]);
        $this->assertSame('new', Widget::topicMovement($stale->id));
        $this->assertNull(Widget::topicMovement($empty->id));
        DB::table('comments')->where('post_id', $old->id)->delete();

        Cache::flush();
        $this->get('/topics')->assertOk()->assertSeeInOrder(['Hot', 'Quiet', 'Old hit', 'Empty first']);
    }
}
