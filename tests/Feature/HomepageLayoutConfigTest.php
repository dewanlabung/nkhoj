<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Post;
use App\Http\Controllers\HomeController;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class HomepageLayoutConfigTest extends TestCase
{
    use RefreshDatabase;

    private ?string $settingsBackup = null;
    private string $settingsPath;

    /**
     * SiteSettingsService writes a real file on disk (storage/app/site_settings.json,
     * gitignored, server-specific), not a DB row — RefreshDatabase doesn't touch it, so
     * back it up and restore it to avoid leaking state into other tests or the container.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsPath = storage_path('app/site_settings.json');
        $this->settingsBackup = File::exists($this->settingsPath) ? File::get($this->settingsPath) : null;

        // The 'array' cache driver used in tests persists across test methods in the
        // same process, but these count-keyed cache entries are only ever meant to
        // live for one request — start each test with a clean slate.
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function tearDown(): void
    {
        if ($this->settingsBackup === null) {
            File::delete($this->settingsPath);
        } else {
            File::put($this->settingsPath, $this->settingsBackup);
        }
        parent::tearDown();
    }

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

    public function test_section_count_clamps_to_configured_bounds(): void
    {
        $this->assertSame(3, HomeController::sectionCount([], 'hero_strip'), 'Falls back to the default when no sections are configured at all.');
        $this->assertSame(3, HomeController::sectionCount([['key' => 'hero_strip']], 'hero_strip'), 'Falls back to the default when the section has no count.');
        $this->assertSame(3, HomeController::sectionCount([['key' => 'hero_strip', 'count' => 0]], 'hero_strip'), 'A falsy 0 is treated as unconfigured and falls back to the default.');
        $this->assertSame(1, HomeController::sectionCount([['key' => 'hero_strip', 'count' => -5]], 'hero_strip'), 'Clamps up to the minimum.');
        $this->assertSame(12, HomeController::sectionCount([['key' => 'hero_strip', 'count' => 999]], 'hero_strip'), 'Clamps down to the maximum.');
        $this->assertSame(7, HomeController::sectionCount([['key' => 'hero_strip', 'count' => 7]], 'hero_strip'), 'Passes a valid value through unchanged.');
        $this->assertSame(48, HomeController::sectionCount([['key' => 'posts_feed', 'count' => 1000]], 'posts_feed'));
    }

    public function test_section_layout_falls_back_to_each_sections_own_default(): void
    {
        $this->assertSame('grid', HomeController::sectionLayout([], 'editors_pick'), 'No sections configured at all.');
        $this->assertSame('list', HomeController::sectionLayout([], 'posts_feed'), 'No sections configured at all.');
        $this->assertSame('list', HomeController::sectionLayout([['key' => 'editors_pick', 'layout' => 'list']], 'editors_pick'));
        $this->assertSame('grid', HomeController::sectionLayout([['key' => 'editors_pick', 'layout' => 'nonsense']], 'editors_pick'), 'An invalid value falls back to the default.');
    }

    public function test_admin_can_save_section_counts_and_category_tabs_sort_mode(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/homepage', [
            'sections' => [
                ['key' => 'hero_strip', 'label' => 'Hero Strip', 'enabled' => '1', 'count' => '5'],
                ['key' => 'stories', 'label' => 'Stories', 'enabled' => '1'],
                ['key' => 'home_top_widgets', 'label' => 'Top Widgets', 'enabled' => '1'],
                ['key' => 'category_tabs', 'label' => 'Category Tabs', 'enabled' => '1', 'count' => '4', 'sort_mode' => 'trending'],
                ['key' => 'editors_pick', 'label' => "Editor's Pick", 'enabled' => '1', 'count' => '2', 'layout' => 'list'],
                ['key' => 'posts_feed', 'label' => 'Posts Feed', 'enabled' => '1', 'count' => '6', 'layout' => 'grid'],
                ['key' => 'home_bottom_widgets', 'label' => 'Bottom Widgets', 'enabled' => '1'],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $saved = app(SiteSettingsService::class)->get()['homepage_sections'];
        $this->assertSame(5, collect($saved)->firstWhere('key', 'hero_strip')['count']);
        $this->assertSame(2, collect($saved)->firstWhere('key', 'editors_pick')['count']);
        $this->assertSame(6, collect($saved)->firstWhere('key', 'posts_feed')['count']);
        $this->assertSame(4, collect($saved)->firstWhere('key', 'category_tabs')['count']);
        $this->assertSame('trending', collect($saved)->firstWhere('key', 'category_tabs')['sort_mode']);
        $this->assertSame('list', collect($saved)->firstWhere('key', 'editors_pick')['layout']);
        $this->assertSame('grid', collect($saved)->firstWhere('key', 'posts_feed')['layout']);
    }

    public function test_posts_feed_ajax_respects_the_configured_count(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);
        foreach (range(1, 9) as $i) {
            $this->publishedPost($author, $category, "Feed post {$i}");
        }

        app(SiteSettingsService::class)->save([
            'homepage_sections' => [
                ['key' => 'posts_feed', 'label' => 'Posts Feed', 'enabled' => true, 'count' => 4],
            ],
        ]);

        $response = $this->get('/?ajax=1');
        $response->assertOk();
        $this->assertSame(4, substr_count($response->getContent(), '<article'));
    }

    public function test_posts_feed_grid_layout_swaps_the_card_style_but_not_the_count(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general2', 'name_en' => 'General2', 'sort_order' => 1, 'is_active' => true]);
        foreach (range(1, 5) as $i) {
            $this->publishedPost($author, $category, "Grid feed post {$i}");
        }

        app(SiteSettingsService::class)->save([
            'homepage_sections' => [
                ['key' => 'posts_feed', 'label' => 'Posts Feed', 'enabled' => true, 'count' => 3, 'layout' => 'grid'],
            ],
        ]);

        $response = $this->get('/?ajax=1');
        $response->assertOk();
        $html = $response->getContent();
        $this->assertSame(3, substr_count($html, '<article'));
        $this->assertStringContainsString('lg:grid-cols-3', $html, 'The grid layout adds the multi-column grid classes.');
        $this->assertStringNotContainsString('hover:text-brand-600">Comment</a>', $html, 'The compact grid card drops the list card\'s inline action row.');
    }

    public function test_editors_pick_list_layout_renders_the_compact_post_card(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general3', 'name_en' => 'General3', 'sort_order' => 1, 'is_active' => true]);
        $this->publishedPost($author, $category, 'A pick in list mode');

        app(SiteSettingsService::class)->save([
            'homepage_sections' => [
                ['key' => 'editors_pick', 'label' => "Editor's Pick", 'enabled' => true, 'count' => 1, 'layout' => 'list'],
            ],
        ]);

        $response = $this->get('/');
        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('A pick in list mode', $html);
        // 'grid grid-cols-3 gap-3' is no longer a safe marker for this widget's own grid
        // wrapper: the header's create-menu modal (rendered on every page) now uses the
        // same classes for its own, unrelated icon grid. The grid card's author-avatar
        // markup is unique to this partial, so assert on that instead.
        $this->assertStringNotContainsString(
            'w-4 h-4 rounded-full bg-brand-100 flex items-center justify-center text-brand-600 font-bold text-xs',
            $html,
            "List mode doesn't render the grid card."
        );
    }

    public function test_topic_bar_limits_and_sorts_by_trending_activity(): void
    {
        // topicTrendingScores() is cached for 15 minutes under a fixed key; the 'array'
        // cache driver used in tests persists across test methods in the same process.
        \Illuminate\Support\Facades\Cache::forget('widget_topic_trending_7d');

        $quiet = Category::create(['slug' => 'quiet-topic', 'name_en' => 'Quiet', 'sort_order' => 1, 'is_active' => true, 'is_featured' => true]);
        $busy = Category::create(['slug' => 'busy-topic', 'name_en' => 'Busy', 'sort_order' => 2, 'is_active' => true, 'is_featured' => true]);
        $silent = Category::create(['slug' => 'silent-topic', 'name_en' => 'Silent', 'sort_order' => 3, 'is_active' => true, 'is_featured' => true]);

        $author = $this->admin();
        foreach (range(1, 5) as $i) {
            $this->publishedPost($author, $busy, "Busy post {$i}");
        }
        $this->publishedPost($author, $quiet, 'One quiet post');
        // $silent gets no recent posts at all.

        $manual = Category::topicBar(null, 10, 'manual');
        $this->assertSame(['quiet-topic', 'busy-topic', 'silent-topic'], $manual->pluck('slug')->all(), 'Manual mode keeps sort_order.');

        $trendingTop2 = Category::topicBar(null, 2, 'trending');
        $this->assertCount(2, $trendingTop2);
        $this->assertSame('busy-topic', $trendingTop2->first()->slug, 'The topic with more recent activity ranks first in trending mode.');
        $this->assertFalse($trendingTop2->contains('slug', 'silent-topic'), 'The limit excludes the least active topic.');
    }

    public function test_a_widget_renders_its_own_configured_limit_even_when_another_instance_of_the_same_type_asks_for_more(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'wtopic', 'name_en' => 'WTopic', 'sort_order' => 1, 'is_active' => true]);
        foreach (range(1, 10) as $i) {
            $this->publishedPost($author, $category, "Popular post {$i}");
        }
        // Give each post a distinct view_count so ordering (and thus the first N) is deterministic.
        Post::where('slug', 'like', 'popular-post-%')->get()->each(fn ($p, $i) => $p->update(['view_count' => 100 - $i]));

        $small = Widget::create(['type' => 'popular_posts', 'title' => 'Small', 'where_to_display' => 'sidebar', 'is_active' => true, 'config' => ['limit' => 3]]);
        $big   = Widget::create(['type' => 'popular_posts', 'title' => 'Big', 'where_to_display' => 'home_top', 'is_active' => true, 'config' => ['limit' => 9]]);

        $data = Widget::dataFor(collect([$small, $big]));
        $this->assertCount(9, $data['popular_posts'], 'The shared fetch pulls enough rows for the widget instance that asked for the most.');

        $smallHtml = view('partials._widget', ['widget' => $small, 'data' => $data])->render();
        $bigHtml = view('partials._widget', ['widget' => $big, 'data' => $data])->render();

        $this->assertSame(3, substr_count($smallHtml, 'href="/posts/popular-post-'));
        $this->assertSame(9, substr_count($bigHtml, 'href="/posts/popular-post-'));
    }

    /**
     * Regression test for the concurrent-session merge that landed the Blog hub's
     * configurable layout alongside this session's configurable item counts: both
     * touched Widget::dataFor() and the sidebar widget partial, so this exercises
     * the merged trending_now (per-instance resolveTrendingNow) and social_proof
     * widget types together with the generic per-type limit path on the same page.
     */
    public function test_blog_hub_renders_with_trending_now_and_social_proof_widgets_in_the_sidebar(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'blogtopic', 'name_en' => 'BlogTopic', 'sort_order' => 1, 'is_active' => true]);
        foreach (range(1, 3) as $i) {
            $this->publishedPost($author, $category, "Blog hub post {$i}");
        }

        Widget::create(['type' => 'trending_now', 'title' => 'Trending', 'where_to_display' => 'sidebar', 'is_active' => true, 'config' => ['post_types' => ['post'], 'window_hours' => 24, 'limit' => 5]]);
        Widget::create(['type' => 'social_proof', 'title' => 'Get Connected', 'where_to_display' => 'sidebar', 'is_active' => true, 'config' => ['reader_count' => '1,000+', 'reader_label' => 'Join us', 'social_links' => [['platform' => 'facebook', 'url' => 'https://facebook.com/example', 'followers' => '1K']]]]);
        Widget::create(['type' => 'popular_posts', 'title' => 'Popular', 'where_to_display' => 'sidebar', 'is_active' => true, 'config' => ['limit' => 3]]);

        $response = $this->get('/blog');
        $response->assertOk();
        $response->assertSee('Get Connected');
        $response->assertSee('facebook.com/example', false);
    }
}
