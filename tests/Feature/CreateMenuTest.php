<?php

namespace Tests\Feature;

use App\Domains\Pages\Http\Controllers\NavigationController;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The "+" button's slide-up (Sngine-style content-type shortcuts: Article, Poll, Recipe, ...)
 * is admin-editable, the same way the App Menu, Mobile Bottom Nav and Profile Drawer are — its
 * own position ("create-menu") in the same multi-menu system. Shared by every page through
 * layouts.app, so Samaj and any other module get the same menu without their own copy.
 */
class CreateMenuTest extends TestCase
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
        Cache::forget('create_menu_items');
        @unlink(storage_path('app/site_settings.json'));
    }

    public function test_default_create_menu_has_the_previously_hardcoded_formats(): void
    {
        $labels = array_column(NavigationController::createMenuItems(true), 'label');

        $this->assertSame([
            'Article', 'Sorted List', 'Table of Contents', 'Trivia Quiz', 'Personality Quiz',
            'Poll', 'Recipe', 'Event', 'Ask Question', 'Create Samaj',
        ], $labels);
    }

    public function test_it_renders_in_the_create_slide_up_on_every_page_sharing_the_layout(): void
    {
        $this->actingAs($this->member());

        // Main site.
        $this->get('/')->assertOk()->assertSeeText('Choose a Post Format')->assertSeeText('Article')->assertSeeText('Recipe');
        // Samaj uses the same layouts.app, so it gets the same menu with no module-specific copy.
        $this->get('/samaj')->assertOk()->assertSeeText('Article')->assertSeeText('Recipe');
    }

    public function test_admin_can_save_a_new_create_menu_and_it_takes_effect_immediately(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/create-menu', [
            'items' => [
                ['icon' => 'blog', 'label' => 'Blog Post', 'description' => 'A blog-style post', 'url' => '/blog/create', 'gradient' => 'indigo', 'popular' => 1, 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $items = NavigationController::createMenuItems(true);
        $this->assertCount(1, $items);
        $this->assertSame('Blog Post', $items[0]['label']);
        $this->assertTrue($items[0]['popular']);

        $this->get('/')->assertSeeText('Blog Post');
    }

    public function test_default_create_menu_layout_is_three_columns_small_cards(): void
    {
        $this->assertSame(['columns' => 3, 'card_size' => 'small'], NavigationController::createMenuLayout());
    }

    public function test_admin_can_switch_to_two_columns_and_medium_cards(): void
    {
        $this->actingAs($this->admin());

        // A real <select> submits its value as a string, not a PHP int — assert with '2' here
        // so this test would have caught the bug where a stored "3" stayed a string and the
        // blade's strict `$_columns === 3` comparison silently fell back to 2 columns regardless
        // of what was saved.
        $this->post('/admin/navigation/create-menu', [
            'columns'   => '2',
            'card_size' => 'medium',
            'items' => [
                ['icon' => 'blog', 'label' => 'Blog Post', 'url' => '/blog/create', 'gradient' => 'indigo', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $this->assertSame(['columns' => 2, 'card_size' => 'medium'], NavigationController::createMenuLayout());

        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('grid-cols-2', $html);
    }

    public function test_an_invalid_column_count_is_rejected(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/create-menu', [
            'columns' => 4,
            'items' => [
                ['icon' => 'blog', 'label' => 'Blog Post', 'url' => '/blog/create', 'gradient' => 'indigo', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertSessionHasErrors('columns');
    }

    public function test_a_non_admin_cannot_save_the_create_menu(): void
    {
        $this->actingAs($this->member());

        $response = $this->post('/admin/navigation/create-menu', [
            'items' => [
                ['icon' => 'blog', 'label' => 'Hack', 'url' => '/x', 'gradient' => 'indigo', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertForbidden();
    }

    public function test_an_unknown_icon_key_is_rejected(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/create-menu', [
            'items' => [
                ['icon' => 'not-a-real-icon', 'label' => 'Bad', 'url' => '/x', 'gradient' => 'indigo', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertSessionHasErrors('items.0.icon');
    }

    public function test_admin_only_item_is_hidden_from_a_regular_member(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/navigation/create-menu', ['items' => [
            ['icon' => 'blog',  'label' => 'Public',     'url' => '/a', 'gradient' => 'indigo', 'is_active' => 1, 'admin_only' => 0],
            ['icon' => 'group', 'label' => 'Admin Only', 'url' => '/b', 'gradient' => 'indigo', 'is_active' => 1, 'admin_only' => 1],
        ]]);

        $forAdmin  = array_column(NavigationController::createMenuItems(true), 'label');
        $forMember = array_column(NavigationController::createMenuItems(false), 'label');

        $this->assertContains('Admin Only', $forAdmin);
        $this->assertNotContains('Admin Only', $forMember);
    }

    public function test_an_upgrade_from_before_create_menu_existed_gets_the_position_seeded(): void
    {
        $this->actingAs($this->admin());
        file_put_contents(storage_path('app/site_settings.json'), json_encode([
            'menus' => [
                ['id' => 'app-menu-1',   'name' => 'App Menu',         'position' => 'app-menu-grid',     'items' => NavigationController::$defaultAppMenu],
                ['id' => 'mobile-nav-1', 'name' => 'Mobile Bottom Nav', 'position' => 'mobile-bottom-bar', 'items' => NavigationController::$defaultMobileNav],
                ['id' => 'profile-drawer-1', 'name' => 'Profile Drawer', 'position' => 'profile-drawer', 'items' => NavigationController::$defaultProfileMenu],
            ],
        ]));

        $this->get('/admin/navigation')->assertOk()->assertSee('Create Menu');

        $settings = json_decode(file_get_contents(storage_path('app/site_settings.json')), true);
        $positions = array_column($settings['menus'], 'position');
        $this->assertContains('create-menu', $positions);
    }
}
