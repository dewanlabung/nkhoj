<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SamajNavSettingsFixTest extends TestCase
{
    private function settingsPath(): string
    {
        return storage_path('app/site_settings.json');
    }

    protected function tearDown(): void
    {
        @unlink($this->settingsPath());
        parent::tearDown();
    }

    public function test_it_rewrites_stale_communities_urls_and_icon_keys(): void
    {
        file_put_contents($this->settingsPath(), json_encode([
            'app_menu' => [
                ['icon' => 'question', 'label' => 'Q&A', 'url' => '/questions', 'gradient' => 'emerald', 'is_active' => true, 'admin_only' => false],
                ['icon' => 'communities', 'label' => 'Communities', 'url' => '/communities', 'gradient' => 'sky', 'is_active' => true, 'admin_only' => false],
                ['icon' => 'communities', 'label' => 'Create Community', 'url' => '/communities/create', 'gradient' => 'sky', 'is_active' => false, 'admin_only' => false],
            ],
            'mobile_nav' => [
                ['slot' => 0, 'icon' => 'home', 'label' => 'Home', 'url' => '/', 'type' => 'regular'],
                ['slot' => 1, 'icon' => 'grid', 'label' => 'Groups', 'url' => '/communities', 'type' => 'regular'],
            ],
        ]));

        $this->artisan('samaj:fix-nav-settings')->assertSuccessful();

        $settings = json_decode(file_get_contents($this->settingsPath()), true);

        $this->assertSame('samaj', $settings['app_menu'][1]['icon']);
        $this->assertSame('Samaj', $settings['app_menu'][1]['label']);
        $this->assertSame('/samaj', $settings['app_menu'][1]['url']);
        $this->assertSame('/samaj/create', $settings['app_menu'][2]['url']);
        $this->assertSame('Create Samaj', $settings['app_menu'][2]['label']);
        $this->assertSame('/samaj', $settings['mobile_nav'][1]['url']);

        // Untouched entries stay exactly as they were.
        $this->assertSame('/questions', $settings['app_menu'][0]['url']);
        $this->assertSame('/', $settings['mobile_nav'][0]['url']);
    }

    public function test_it_is_idempotent_and_a_no_op_once_nothing_is_stale(): void
    {
        file_put_contents($this->settingsPath(), json_encode([
            'app_menu' => [
                ['icon' => 'samaj', 'label' => 'Samaj', 'url' => '/samaj', 'gradient' => 'sky', 'is_active' => true, 'admin_only' => false],
            ],
        ]));

        $before = file_get_contents($this->settingsPath());

        $this->artisan('samaj:fix-nav-settings')->assertSuccessful();

        $this->assertJsonStringEqualsJsonString($before, file_get_contents($this->settingsPath()));
    }

    public function test_it_does_nothing_when_no_settings_file_exists(): void
    {
        @unlink($this->settingsPath());

        $this->artisan('samaj:fix-nav-settings')->assertSuccessful();

        $this->assertFileDoesNotExist($this->settingsPath());
    }

    /** Since the "multiple named menus" feature, app_menu/mobile_nav live inside settings.menus[*] keyed by position. */
    public function test_it_also_fixes_stale_references_inside_the_new_menus_shape(): void
    {
        file_put_contents($this->settingsPath(), json_encode([
            'menus' => [
                ['id' => 'app-menu-1', 'name' => 'App Menu', 'position' => 'app-menu-grid', 'items' => [
                    ['icon' => 'communities', 'label' => 'Communities', 'url' => '/communities', 'gradient' => 'sky', 'is_active' => true, 'admin_only' => false],
                ]],
                ['id' => 'mobile-nav-1', 'name' => 'Mobile Bottom Nav', 'position' => 'mobile-bottom-bar', 'items' => [
                    ['slot' => 1, 'icon' => 'grid', 'label' => 'Groups', 'url' => '/communities', 'type' => 'regular'],
                ]],
            ],
        ]));

        Cache::put('mobile_nav_items', ['stale'], 600);
        $this->artisan('samaj:fix-nav-settings')->assertSuccessful();

        $settings = json_decode(file_get_contents($this->settingsPath()), true);
        $appMenu  = collect($settings['menus'])->firstWhere('position', 'app-menu-grid')['items'];
        $mobile   = collect($settings['menus'])->firstWhere('position', 'mobile-bottom-bar')['items'];

        $this->assertSame('samaj', $appMenu[0]['icon']);
        $this->assertSame('Samaj', $appMenu[0]['label']);
        $this->assertSame('/samaj', $appMenu[0]['url']);
        $this->assertSame('/samaj', $mobile[0]['url']);
        $this->assertFalse(Cache::has('mobile_nav_items'));
    }

    public function test_it_clears_the_app_menu_cache_so_the_fix_is_visible_immediately(): void
    {
        Cache::put('app_menu_items', [['icon' => 'communities', 'url' => '/communities']], 600);

        file_put_contents($this->settingsPath(), json_encode([
            'app_menu' => [['icon' => 'communities', 'label' => 'Communities', 'url' => '/communities', 'gradient' => 'sky', 'is_active' => true, 'admin_only' => false]],
        ]));

        $this->artisan('samaj:fix-nav-settings')->assertSuccessful();

        $this->assertFalse(Cache::has('app_menu_items'));
    }
}
