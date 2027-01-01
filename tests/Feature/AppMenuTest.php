<?php

namespace Tests\Feature;

use App\Domains\Pages\Http\Controllers\NavigationController;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The mobile hamburger "More" grid and the desktop sidebar used to be two
 * separate hardcoded lists (resources/views/partials/site-header.blade.php
 * and resources/views/homepage/_menu.blade.php) that didn't even agree with
 * each other, and neither included Blog, Stories or Polls. They now render
 * from one shared, admin-editable list (App\Domains\Pages\Http\Controllers\
 * NavigationController::appMenuItems()), edited from /admin/navigation's
 * "App Menu" tab — Facebook-style: one configured item set, two surfaces.
 */
class AppMenuTest extends TestCase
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

    private function member(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('app_menu_items');
        @unlink(storage_path('app/site_settings.json'));
    }

    public function test_default_app_menu_includes_the_previously_missing_modules(): void
    {
        $labels = array_column(NavigationController::appMenuItems(true), 'label');

        $this->assertContains('Blog', $labels);
        $this->assertContains('Stories', $labels);
        $this->assertContains('Polls', $labels);
    }

    public function test_admin_only_tile_is_hidden_from_a_regular_member(): void
    {
        $forAdmin  = array_column(NavigationController::appMenuItems(true), 'label');
        $forMember = array_column(NavigationController::appMenuItems(false), 'label');

        $this->assertContains('Admin Panel', $forAdmin);
        $this->assertNotContains('Admin Panel', $forMember);
    }

    public function test_desktop_sidebar_and_mobile_hamburger_grid_both_render_the_same_configured_items(): void
    {
        $this->actingAs($this->member());

        $home = $this->get('/');
        $home->assertOk();
        $home->assertSeeText('Blog');
        $home->assertSeeText('Polls');
        $home->assertSeeText('Stories');
        $home->assertDontSeeText('Admin Panel');
    }

    public function test_admin_can_save_a_new_app_menu_and_it_takes_effect_immediately(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/app-menu', [
            'items' => [
                ['icon' => 'blog', 'label' => 'Our Blog', 'url' => '/blog', 'gradient' => 'orange', 'is_active' => 1, 'admin_only' => 0],
                ['icon' => 'poll', 'label' => 'Polls',    'url' => '/polls', 'gradient' => 'emerald', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $items = NavigationController::appMenuItems(true);
        $this->assertCount(2, $items);
        $this->assertSame('Our Blog', $items[0]['label']);

        $this->get('/')->assertSeeText('Our Blog');
    }

    public function test_a_non_admin_cannot_save_the_app_menu(): void
    {
        $this->actingAs($this->member());

        $response = $this->post('/admin/navigation/app-menu', [
            'items' => [
                ['icon' => 'blog', 'label' => 'Hack', 'url' => '/blog', 'gradient' => 'orange', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertForbidden();
    }

    public function test_an_unknown_icon_key_is_rejected(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/app-menu', [
            'items' => [
                ['icon' => 'not-a-real-icon', 'label' => 'Bad', 'url' => '/x', 'gradient' => 'orange', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertSessionHasErrors('items.0.icon');
    }
}
