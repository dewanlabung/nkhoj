<?php

namespace Tests\Feature;

use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Mobile bottom nav slots can be reordered; position 3 is always the centre button. */
class MobileNavOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(storage_path('app/site_settings.json'));
    }

    private function signIn(): void
    {
        $name = Str::random(8);
        $this->actingAs(User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]));
    }

    private function slots(array $order): array
    {
        return array_map(fn ($s) => ['icon' => $s[0], 'label' => $s[1], 'url' => $s[2]], $order);
    }

    public function test_the_submitted_order_is_saved_and_position_three_becomes_the_centre(): void
    {
        $this->signIn();

        $this->post('/admin/navigation/mobile-nav', ['slots' => $this->slots([
            ['search', 'Explore', '/search'], ['write', 'Write', '/write'], ['home', 'Home', '/'],
            ['bell', 'Inbox', '/notifications'], ['user', 'Me', '/profile'],
        ])])->assertSessionHas('success');

        $nav = json_decode(file_get_contents(storage_path('app/site_settings.json')), true)['mobile_nav'];
        $this->assertSame(['Explore', 'Write', 'Home', 'Inbox', 'Me'], array_column($nav, 'label'));
        $this->assertSame('center', $nav[2]['type']);
        $this->assertSame('regular', $nav[1]['type']);

        // A non-Write item moved to the centre must link to its own page, not open the create menu.
        $html = $this->get('/search')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<a data-prefetch href="/"\s+class="rounded-full[^>]*title="Home"#s', $html);
    }

    public function test_the_editor_offers_drag_and_arrow_reordering(): void
    {
        $this->signIn();

        $this->get('/admin/navigation')->assertOk()
            ->assertSee('Drag to reorder')
            ->assertSee('move(i, i - 1)', false);
    }
}
