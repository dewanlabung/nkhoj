<?php

namespace Tests\Feature;

use App\Models\Core\NavigationItem;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Homepage, Navigation, Themes, Widgets and Appearance: what is saved in admin reaches the site. */
class AdminPagesRoundTripTest extends TestCase
{
    use RefreshDatabase;

    private string $path;
    private ?string $original = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = storage_path('app/site_settings.json');
        $this->original = is_file($this->path) ? file_get_contents($this->path) : null;
        @unlink($this->path);
        Cache::flush();

        $name = Str::random(8);
        $this->actingAs(User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]));
    }

    protected function tearDown(): void
    {
        $this->original === null ? @unlink($this->path) : file_put_contents($this->path, $this->original);
        parent::tearDown();
    }

    private function settings(): array
    {
        return json_decode(file_get_contents($this->path), true);
    }

    private function home(): string
    {
        return $this->get('/')->assertOk()->getContent();
    }

    public function test_first_save_from_navigation_or_themes_keeps_the_shipped_defaults(): void
    {
        $defaults = array_keys(json_decode(file_get_contents(resource_path('data/site_settings.default.json')), true));

        $this->get('/admin/navigation')->assertOk();
        $this->assertSame([], array_diff($defaults, array_keys($this->settings())));

        unlink($this->path);
        $this->post('/admin/themes/news/activate');
        $this->assertSame([], array_diff($defaults, array_keys($this->settings())));
    }

    public function test_a_switched_off_sub_menu_item_is_hidden(): void
    {
        $item = fn (array $extra) => NavigationItem::create($extra + [
            'type' => 'custom', 'url' => '/blog', 'language' => 'en', 'sort_order' => 1, 'is_active' => true, 'open_in' => '_self',
        ]);
        $parent = $item(['label' => 'ParentEntry']);
        $item(['label' => 'KeptChild', 'parent_id' => $parent->id]);
        $child = $item(['label' => 'SwitchedOffChild', 'parent_id' => $parent->id]);
        $this->assertStringContainsString('SwitchedOffChild', $this->home());

        $this->putJson("/admin/navigation/{$child->id}", ['is_active' => 0])->assertOk();

        $html = $this->home();
        $this->assertStringContainsString('KeptChild', $html);
        $this->assertStringNotContainsString('SwitchedOffChild', $html);
    }

    public function test_theme_appearance_homepage_and_widgets_reach_the_site(): void
    {
        $this->post('/admin/themes/minimal/activate');
        $this->post('/admin/appearance', [
            'brand_color' => '#112233', 'border_radius' => '0', 'font_scale' => '1.1', 'custom_css' => '.probe-rule{color:red}',
        ]);
        $this->post('/admin/widgets', ['type' => 'about_us', 'title' => 'TopZoneWidget', 'where_to_display' => 'home_top'])
            ->assertSessionHas('success');

        $html = $this->home();
        foreach (['data-layout="minimal"', '#112233', '--be-radius: 0;', '--be-font-scale: 1.1', '.probe-rule', 'TopZoneWidget'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $this->post('/admin/homepage', ['sections' => [
            ['key' => 'home_top_widgets', 'label' => 'Top', 'enabled' => '0'],
            ['key' => 'posts_feed', 'label' => 'Posts', 'enabled' => '1', 'count' => '6', 'layout' => 'grid'],
        ]])->assertSessionHas('success');
        $this->assertStringNotContainsString('TopZoneWidget', $this->home());
        $this->assertSame(6, $this->settings()['homepage_sections'][1]['count']);

        $widget = Widget::where('title', 'TopZoneWidget')->firstOrFail();
        $this->put("/admin/widgets/{$widget->id}", ['type' => 'about_us', 'title' => 'RenamedWidget', 'where_to_display' => 'sidebar', 'is_active' => '1']);
        $this->assertStringContainsString('RenamedWidget', $this->home());

        $this->delete("/admin/widgets/{$widget->id}");
        $this->assertStringNotContainsString('RenamedWidget', $this->home());
    }

    public function test_every_widget_type_saves_and_renders(): void
    {
        foreach (array_keys(Widget::types()) as $type) {
            $this->post('/admin/widgets', ['type' => $type, 'title' => "Type $type", 'where_to_display' => 'sidebar'])
                ->assertSessionHas('success');
        }
        $this->home();
        $this->get('/blog')->assertOk();
        foreach (Widget::all() as $widget) {
            $this->get("/admin/widgets/{$widget->id}/edit")->assertOk();
        }
    }
}
