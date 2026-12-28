<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Post;
use App\Domains\QnA\Models\Question;
use App\Jobs\IndexSearchBatchJob;
use App\Models\Core\SearchIndex;
use App\Models\Core\SearchIndexBuild;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchIndexTest extends TestCase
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

    private function publishedPost(User $author, Category $category, string $title): Post
    {
        return Post::create([
            'uuid' => (string) Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'slug' => Str::slug($title) . '-' . Str::random(6), 'title' => $title,
            'excerpt' => 'excerpt', 'status' => 'published', 'post_format' => 'article', 'published_at' => now(),
        ]);
    }

    public function test_publishing_a_post_indexes_it_in_real_time_without_a_rebuild(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);

        $post = $this->publishedPost($author, $category, 'Searchable post title');

        $row = SearchIndex::where('indexable_type', 'post')->where('indexable_id', $post->id)->first();
        $this->assertNotNull($row, 'Saving a published post indexes it immediately, no rebuild needed.');
        $this->assertSame('Searchable post title', $row->title);
        $this->assertSame('/posts/' . $post->slug, $row->url);
        $this->assertTrue($row->is_active);
    }

    public function test_unpublishing_a_post_removes_it_from_the_index(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);
        $post = $this->publishedPost($author, $category, 'Will be unpublished');

        $this->assertNotNull(SearchIndex::where('indexable_type', 'post')->where('indexable_id', $post->id)->first());

        $post->update(['status' => 'draft']);

        $this->assertNull(
            SearchIndex::where('indexable_type', 'post')->where('indexable_id', $post->id)->first(),
            'An instance-level update() fires model events, so the observer drops it once it is no longer eligible.'
        );
    }

    public function test_pending_questions_are_not_indexed_but_open_ones_are(): void
    {
        $author = $this->admin();

        $pending = Question::create(['user_id' => $author->id, 'title' => 'Pending question', 'slug' => 'pending-q-' . Str::random(6), 'content' => 'body', 'status' => 'pending']);
        $open = Question::create(['user_id' => $author->id, 'title' => 'Open question', 'slug' => 'open-q-' . Str::random(6), 'content' => 'body', 'status' => 'open']);

        $this->assertNull(SearchIndex::where('indexable_type', 'question')->where('indexable_id', $pending->id)->first());
        $this->assertNotNull(SearchIndex::where('indexable_type', 'question')->where('indexable_id', $open->id)->first());
    }

    public function test_rebuild_job_indexes_everything_and_marks_the_build_complete(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);
        foreach (range(1, 5) as $i) {
            $this->publishedPost($author, $category, "Rebuild test post {$i}");
        }
        Question::create(['user_id' => $author->id, 'title' => 'Rebuild test question', 'slug' => 'rebuild-q-' . Str::random(6), 'content' => 'body', 'status' => 'open']);

        // Real-time sync already indexed these on creation — wipe the index to
        // prove the rebuild alone can repopulate it from scratch.
        SearchIndex::query()->delete();

        $build = SearchIndexBuild::create(['status' => 'building', 'total' => 6, 'started_at' => now()]);
        IndexSearchBatchJob::dispatch($build->id, 'post', 0, 2); // small chunk size to exercise self-chaining

        $build->refresh();
        $this->assertSame('complete', $build->status);
        $this->assertSame(6, $build->indexed);
        $this->assertSame(6, SearchIndex::count());
    }

    public function test_admin_search_index_page_shows_stats_and_can_trigger_a_rebuild(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);
        $this->publishedPost($author, $category, 'Admin page stats post');

        $response = $this->actingAs($author)->get('/admin/search-index');
        $response->assertOk();
        $response->assertSee('Search Index');
        $response->assertSee('Index Progress');

        $rebuild = $this->actingAs($author)->post('/admin/search-index/rebuild');
        $rebuild->assertRedirect();
        $this->assertSame('complete', SearchIndexBuild::latest('id')->first()->status);
    }

    public function test_non_admin_cannot_reach_the_search_index_page(): void
    {
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => 'plain', 'username' => 'plain' . Str::random(6),
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'reader',
        ]);

        $this->actingAs($user)->get('/admin/search-index')->assertForbidden();
    }
}
