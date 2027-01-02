<?php

namespace Tests\Feature;

use App\Domains\Pages\Http\Controllers\NavigationController;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The mobile "Me" pull-up menu's middle section (between the pinned profile card and the
 * pinned Sign Out button) is admin-editable, the same way the App Menu and Mobile Bottom
 * Nav are — its own position ("profile-drawer") in the same multi-menu system.
 */
class ProfileMenuTest extends TestCase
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
        Cache::forget('profile_menu_items');
        @unlink(storage_path('app/site_settings.json'));
    }

    public function test_default_profile_menu_has_the_previously_hardcoded_items(): void
    {
        $labels = array_column(NavigationController::profileMenuItems(true), 'label');

        $this->assertSame(['Hashtags', 'Badges', 'My wallet', 'My Account'], $labels);
    }

    public function test_it_renders_between_the_profile_card_and_sign_out_on_the_me_drawer(): void
    {
        $this->actingAs($this->member());

        $response = $this->get('/');
        $response->assertOk();
        $response->assertSeeText('View Profile');
        $response->assertSeeText('Hashtags');
        $response->assertSeeText('Badges');
        $response->assertSeeText('My wallet');
        $response->assertSeeText('Sign Out');
    }

    /** Tapping the bottom-nav "Me" slot opens its own compact sheet — not the full hamburger
     *  menu with the Write-a-post button and app-menu tile grid below it. */
    public function test_the_me_sheet_is_separate_from_the_full_hamburger_menu(): void
    {
        $this->actingAs($this->member());

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('profileSheet = true', $html, 'the Me slot opens its own sheet');
        $this->assertSame(1, substr_count($html, 'Write a post'), 'the write-post tile stays inside the hamburger only');
        // Once in the (untouched, out of scope) desktop top-bar dropdown, once inside the hamburger drawer, once in the Me sheet.
        $this->assertSame(3, substr_count($html, 'My wallet'));
    }

    public function test_admin_can_save_a_new_profile_menu_and_it_takes_effect_immediately(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/profile-menu', [
            'items' => [
                ['icon' => 'wallet', 'label' => 'Wallet', 'url' => '/wallet', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $items = NavigationController::profileMenuItems(true);
        $this->assertCount(1, $items);
        $this->assertSame('Wallet', $items[0]['label']);

        $this->get('/')->assertSeeText('Wallet');
    }

    public function test_a_non_admin_cannot_save_the_profile_menu(): void
    {
        $this->actingAs($this->member());

        $response = $this->post('/admin/navigation/profile-menu', [
            'items' => [
                ['icon' => 'wallet', 'label' => 'Hack', 'url' => '/x', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertForbidden();
    }

    public function test_an_unknown_icon_key_is_rejected(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post('/admin/navigation/profile-menu', [
            'items' => [
                ['icon' => 'not-a-real-icon', 'label' => 'Bad', 'url' => '/x', 'is_active' => 1, 'admin_only' => 0],
            ],
        ]);

        $response->assertSessionHasErrors('items.0.icon');
    }

    public function test_admin_only_item_is_hidden_from_a_regular_member(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/navigation/profile-menu', ['items' => [
            ['icon' => 'wallet', 'label' => 'Public', 'url' => '/a', 'is_active' => 1, 'admin_only' => 0],
            ['icon' => 'admin',  'label' => 'Admin Only', 'url' => '/b', 'is_active' => 1, 'admin_only' => 1],
        ]]);

        $forAdmin  = array_column(NavigationController::profileMenuItems(true), 'label');
        $forMember = array_column(NavigationController::profileMenuItems(false), 'label');

        $this->assertContains('Admin Only', $forAdmin);
        $this->assertNotContains('Admin Only', $forMember);
    }

    public function test_an_upgrade_from_before_profile_drawer_existed_gets_the_position_seeded(): void
    {
        $this->actingAs($this->admin());
        file_put_contents(storage_path('app/site_settings.json'), json_encode([
            'menus' => [
                ['id' => 'app-menu-1',   'name' => 'App Menu',         'position' => 'app-menu-grid',     'items' => NavigationController::$defaultAppMenu],
                ['id' => 'mobile-nav-1', 'name' => 'Mobile Bottom Nav', 'position' => 'mobile-bottom-bar', 'items' => NavigationController::$defaultMobileNav],
            ],
        ]));

        $this->get('/admin/navigation')->assertOk()->assertSee('Profile Drawer');

        $settings = json_decode(file_get_contents(storage_path('app/site_settings.json')), true);
        $positions = array_column($settings['menus'], 'position');
        $this->assertContains('profile-drawer', $positions);
    }
}
