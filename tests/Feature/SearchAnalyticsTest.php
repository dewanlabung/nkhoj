<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Post;
use App\Models\UserEngagement\User;
use App\Services\GeoIp;
use App\Support\DeviceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchAnalyticsTest extends TestCase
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

    public function test_geoip_resolves_a_known_nepal_range_and_handles_unknown_ips(): void
    {
        $this->assertSame('NP', GeoIp::countryFor('27.34.0.0'));
        $this->assertSame('US', GeoIp::countryFor('8.8.8.8'));
        $this->assertNull(GeoIp::countryFor('127.0.0.1'), 'Not in any delegated public range.');
        $this->assertNull(GeoIp::countryFor('::1'), 'IPv6 is not covered by this dataset.');
        $this->assertNull(GeoIp::countryFor(null));
    }

    public function test_device_type_detection(): void
    {
        $this->assertSame('mobile', DeviceType::fromUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148'));
        $this->assertSame('tablet', DeviceType::fromUserAgent('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)'));
        $this->assertSame('desktop', DeviceType::fromUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120'));
        $this->assertSame('bot', DeviceType::fromUserAgent('Mozilla/5.0 (compatible; Googlebot/2.1)'));
        $this->assertSame('unknown', DeviceType::fromUserAgent(null));
    }

    public function test_a_search_logs_country_device_and_type(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);
        Post::create([
            'uuid' => (string) Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'slug' => 'searchable-post', 'title' => 'Findable via search',
            'excerpt' => 'excerpt', 'status' => 'published', 'post_format' => 'article', 'published_at' => now(),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '27.34.0.0'])
            ->get('/search?q=Findable&type=posts', ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148'])
            ->assertOk();

        $log = \DB::table('search_logs')->where('query', 'Findable')->first();
        $this->assertNotNull($log);
        $this->assertSame('NP', $log->country);
        $this->assertSame('posts', $log->search_type);
    }

    public function test_admin_search_analytics_page_shows_the_new_breakdowns(): void
    {
        $admin = $this->admin();
        \DB::table('search_logs')->insert([
            'query' => 'test query', 'results_count' => 1, 'ip' => '27.34.0.0',
            'country' => 'NP', 'device_type' => 'mobile', 'search_type' => 'all', 'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/admin/search-analytics');
        $response->assertOk();
        $response->assertSee('Top Countries');
        $response->assertSee('Device');
        $response->assertSee('Search Type');
        $response->assertSee('NP');
    }

    public function test_search_results_page_marks_up_results_for_click_tracking(): void
    {
        $author = $this->admin();
        $category = Category::create(['slug' => 'general2', 'name_en' => 'General', 'sort_order' => 1, 'is_active' => true]);
        $post = Post::create([
            'uuid' => (string) Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'slug' => 'clickable-post', 'title' => 'Clickable via search',
            'excerpt' => 'excerpt', 'status' => 'published', 'post_format' => 'article', 'published_at' => now(),
        ]);

        $response = $this->get('/search?q=Clickable&type=posts');
        $response->assertOk();
        $response->assertSee('data-search-result', false);
        $response->assertSee('data-result-type="post"', false);
        $response->assertSee('data-result-id="' . $post->id . '"', false);
        $response->assertSee('data-position="1"', false);
    }

    public function test_a_search_result_click_is_recorded(): void
    {
        \DB::table('search_logs')->insert([
            'query' => 'clicked query', 'results_count' => 1, 'ip' => '27.34.0.0', 'created_at' => now(),
        ]);
        $logId = \DB::table('search_logs')->where('query', 'clicked query')->value('id');

        $response = $this->postJson('/search/click', [
            'search_log_id' => $logId, 'result_type' => 'post', 'result_id' => 42, 'position' => 2,
        ]);
        $response->assertOk();

        $this->assertDatabaseHas('search_result_clicks', [
            'search_log_id' => $logId, 'result_type' => 'post', 'result_id' => 42, 'position' => 2,
        ]);
    }

    public function test_a_search_result_click_rejects_an_unknown_result_type(): void
    {
        $response = $this->postJson('/search/click', [
            'result_type' => 'not-a-real-type', 'result_id' => 1, 'position' => 1,
        ]);
        $response->assertStatus(422);
        $this->assertDatabaseCount('search_result_clicks', 0);
    }

    public function test_admin_search_analytics_shows_ctr_and_average_position_for_a_query(): void
    {
        $admin = $this->admin();
        \DB::table('search_logs')->insert([
            'query' => 'console style', 'results_count' => 3, 'ip' => '27.34.0.0', 'created_at' => now(),
        ]);
        $logId = \DB::table('search_logs')->where('query', 'console style')->value('id');

        \DB::table('search_result_clicks')->insert([
            'search_log_id' => $logId, 'result_type' => 'post', 'result_id' => 1, 'position' => 2, 'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/admin/search-analytics');
        $response->assertOk();
        $response->assertSee('Overall CTR');
        $response->assertSee('Result Clicks');
        $response->assertSee('100%'); // 1 click / 1 search for this query
        $response->assertSee('pos. 2');
    }
}
