<?php

namespace Tests\Feature;

use App\Domains\Pages\Http\Controllers\NavigationController;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Several named menus can exist per position (app-menu-grid, mobile-bottom-bar); the first one saved is the one that renders. */
class NavigationMenuManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(storage_path('app/site_settings.json'));
        Cache::forget('app_menu_items');
        Cache::forget('mobile_nav_items');
    }

    private function signIn(): void
    {
        $name = Str::random(8);
        $this->actingAs(User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]));
    }

    private function menus(): array
    {
        return json_decode(file_get_contents(storage_path('app/site_settings.json')), true)['menus'];
    }

    public function test_a_fresh_site_migrates_to_one_menu_per_known_position(): void
    {
        $this->signIn();
        $this->get('/admin/navigation')->assertOk()->assertSee('App Menu')->assertSee('Mobile Bottom Nav');

        $menus = $this->menus();
        $this->assertSame(['app-menu-grid', 'mobile-bottom-bar', 'profile-drawer', 'create-menu'], array_column($menus, 'position'));
        $this->assertSame(NavigationController::$defaultAppMenu, $menus[0]['items']);
        $this->assertSame(NavigationController::$defaultMobileNav, $menus[1]['items']);
        $this->assertSame(NavigationController::$defaultProfileMenu, $menus[2]['items']);
        $this->assertSame(NavigationController::$defaultCreateMenu, $menus[3]['items']);
    }

    public function test_a_new_menu_starts_as_a_copy_and_does_not_render_until_activated(): void
    {
        $this->signIn();
        $this->get('/admin/navigation'); // trigger migration

        $this->post('/admin/navigation/menus', ['name' => 'Seasonal App Menu', 'position' => 'app-menu-grid'])
            ->assertSessionHas('success');

        $appMenus = collect($this->menus())->where('position', 'app-menu-grid')->values();
        $this->assertCount(2, $appMenus);
        $this->assertSame('Seasonal App Menu', $appMenus[1]['name']);
        $this->assertSame(NavigationController::$defaultAppMenu, $appMenus[1]['items'], 'a new menu starts as a copy of the active one');

        // Still rendering the original (first/active) menu, not the new draft.
        $this->assertSame(NavigationController::$defaultAppMenu, NavigationController::appMenuItems(true));

        $this->post("/admin/navigation/menus/{$appMenus[1]['id']}/activate")->assertSessionHas('success');
        $appMenus = collect($this->menus())->where('position', 'app-menu-grid')->values();
        $this->assertSame('Seasonal App Menu', $appMenus[0]['name'], 'activating moves it to the front');
        Cache::forget('app_menu_items');
        $this->assertSame(NavigationController::$defaultAppMenu, NavigationController::appMenuItems(true), 'still the same items, now under the new name');
    }

    public function test_a_menu_can_be_renamed_and_deleted_but_never_down_to_zero_for_a_position(): void
    {
        $this->signIn();
        $this->get('/admin/navigation');
        $menus = $this->menus();
        $mobileNavId = collect($menus)->firstWhere('position', 'mobile-bottom-bar')['id'];

        $this->put("/admin/navigation/menus/{$mobileNavId}", ['name' => 'Default Bottom Nav'])->assertSessionHas('success');
        $this->assertSame('Default Bottom Nav', collect($this->menus())->firstWhere('position', 'mobile-bottom-bar')['name']);

        // Only one menu for mobile-bottom-bar — refuse to delete it.
        $this->delete("/admin/navigation/menus/{$mobileNavId}")->assertSessionHas('error');
        $this->assertCount(4, $this->menus());

        $this->post('/admin/navigation/menus', ['name' => 'Backup Bottom Nav', 'position' => 'mobile-bottom-bar']);
        $this->delete("/admin/navigation/menus/{$mobileNavId}")->assertSessionHas('success');
        $this->assertCount(4, $this->menus());
        $this->assertSame(['Backup Bottom Nav'], array_column(array_filter($this->menus(), fn ($m) => $m['position'] === 'mobile-bottom-bar'), 'name'));
    }

    public function test_saving_the_app_menu_form_writes_into_whichever_menu_is_active(): void
    {
        $this->signIn();
        $this->get('/admin/navigation'); // migrate
        $this->post('/admin/navigation/menus', ['name' => 'Draft', 'position' => 'app-menu-grid']);
        $draftId = collect($this->menus())->where('position', 'app-menu-grid')->last()['id'];
        $this->post("/admin/navigation/menus/{$draftId}/activate");

        $this->post('/admin/navigation/app-menu', ['items' => [
            ['icon' => 'blog', 'label' => 'Blog', 'url' => '/blog', 'gradient' => 'orange', 'is_active' => true, 'admin_only' => false],
        ]])->assertSessionHas('success');

        $menus = collect($this->menus())->where('position', 'app-menu-grid')->values();
        $this->assertSame('Draft', $menus[0]['name'], 'the active one got the save');
        $this->assertSame(['Blog'], array_column($menus[0]['items'], 'label'));
        $this->assertSame(NavigationController::$defaultAppMenu, $menus[1]['items'], 'the inactive one is untouched');
    }
}
