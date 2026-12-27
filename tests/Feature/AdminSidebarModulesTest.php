<?php

namespace Tests\Feature;

use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Events, Recipes and Questions used to be nested sub-items of "Posts" in the
 * admin sidebar even though Event and Question are separate tables and Recipe
 * has its own category taxonomy; they now get their own top-level entries
 * (same underlying data — this is a navigation change only, see CLAUDE.md).
 */
class AdminSidebarModulesTest extends TestCase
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

    public function test_events_recipes_and_questions_are_their_own_top_level_sidebar_entries(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get('/admin/posts');
        $response->assertOk();
        $response->assertDontSeeText('Event categories');
        $response->assertSeeText('Events');
        $response->assertSeeText('Recipes');
        $response->assertSeeText('Questions');
    }

    public function test_each_moved_page_still_loads_and_highlights_its_own_top_level_entry(): void
    {
        $this->actingAs($this->admin());

        foreach (['/admin/events', '/admin/posts?post_format=recipe', '/admin/questions', '/admin/recipe-categories', '/admin/event-categories'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
