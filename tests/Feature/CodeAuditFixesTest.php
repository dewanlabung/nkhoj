<?php

namespace Tests\Feature;

use App\Models\Memberships\MembershipPlan;
use App\Models\Memberships\Subscription;
use App\Models\UserEngagement\User;
use App\Services\GeminiClient;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fixes from the 2027-01-02 code audit: the Stripe webhook, broken routes and API keys in addresses. */
class CodeAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_audit_test_secret';

    private array $settingsBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsBefore = app(SiteSettingsService::class)->get();
        app(SiteSettingsService::class)->save(['stripe_webhook_secret' => self::SECRET] + $this->settingsBefore);
    }

    protected function tearDown(): void
    {
        app(SiteSettingsService::class)->save($this->settingsBefore);
        parent::tearDown();
    }

    private function checkoutEvent(): array
    {
        $name = Str::random(8);
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
        $plan = MembershipPlan::create(['name' => 'Pro', 'slug' => 'pro-' . Str::random(6), 'price' => 500, 'billing_cycle' => 'monthly']);

        return [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_' . Str::random(10), 'payment_status' => 'paid',
                'metadata' => ['user_id' => $user->id, 'plan_id' => $plan->id],
            ]],
        ];
    }

    private function postWebhook(string $payload, ?string $signature)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($signature !== null) {
            $server['HTTP_STRIPE_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/webhook/stripe', [], [], [], $server, $payload);
    }

    private function sign(string $payload, int $time, string $secret = self::SECRET): string
    {
        return 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $payload, $secret);
    }

    public function test_the_stripe_webhook_is_left_out_of_the_csrf_check(): void
    {
        $route = Route::getRoutes()->match(Request::create('/webhook/stripe', 'POST'));

        $this->assertContains(PreventRequestForgery::class, $route->excludedMiddleware());
    }

    public function test_an_unsigned_stripe_event_cannot_switch_on_a_membership(): void
    {
        $payload = json_encode($this->checkoutEvent());

        $this->postWebhook($payload, null)->assertStatus(400);
        $this->assertSame(0, Subscription::count());
    }

    public function test_a_wrongly_signed_or_stale_stripe_event_is_refused(): void
    {
        $payload = json_encode($this->checkoutEvent());

        $this->postWebhook($payload, $this->sign($payload, time(), 'whsec_someone_else'))->assertStatus(400);
        $this->postWebhook($payload, $this->sign($payload, time() - 3600))->assertStatus(400);
        $this->postWebhook($payload, 'garbage-without-equals-signs')->assertStatus(400);
        $this->assertSame(0, Subscription::count());
    }

    public function test_no_saved_webhook_secret_refuses_every_event(): void
    {
        app(SiteSettingsService::class)->save(['stripe_webhook_secret' => ''] + $this->settingsBefore);
        $payload = json_encode($this->checkoutEvent());

        $this->postWebhook($payload, $this->sign($payload, time()))->assertStatus(400);
        $this->assertSame(0, Subscription::count());
    }

    public function test_a_signed_paid_checkout_switches_the_membership_on(): void
    {
        $event = $this->checkoutEvent();
        $payload = json_encode($event);

        $this->postWebhook($payload, $this->sign($payload, time()))->assertOk();

        $sub = Subscription::first();
        $this->assertNotNull($sub);
        $this->assertSame('active', $sub->status);
        $this->assertEquals($event['data']['object']['metadata']['user_id'], $sub->user_id);
    }

    public function test_a_checkout_whose_payment_has_not_cleared_waits(): void
    {
        $event = $this->checkoutEvent();
        $event['data']['object']['payment_status'] = 'unpaid';
        $payload = json_encode($event);

        $this->postWebhook($payload, $this->sign($payload, time()))->assertOk();
        $this->assertSame(0, Subscription::count());
    }

    public function test_every_route_points_at_a_controller_method_that_exists(): void
    {
        $broken = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if ($action === 'Closure' || !str_contains($action, '@') && !class_exists($action)) {
                continue;
            }
            [$class, $method] = str_contains($action, '@') ? explode('@', $action, 2) : [$action, '__invoke'];
            if (!class_exists($class) || !method_exists($class, $method)) {
                $broken[] = implode('|', $route->methods()) . ' /' . $route->uri() . " -> {$action}";
            }
            foreach ($route->excludedMiddleware() as $excluded) {
                if (!class_exists($excluded)) {
                    $broken[] = '/' . $route->uri() . " leaves out a middleware that does not exist: {$excluded}";
                }
            }
        }

        $this->assertSame([], $broken);
    }

    public function test_the_old_public_ai_routes_are_gone(): void
    {
        $this->postJson('/api/ai/author', ['action' => 'seo', 'content' => 'x'])->assertNotFound();
        $this->postJson('/api/ai/moderation', ['content' => 'x', 'type' => 'comment'])->assertNotFound();
    }

    public function test_the_gemini_key_goes_in_a_header_not_the_address(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'hello']]]]],
        ])]);

        $this->assertSame('hello', app(GeminiClient::class)->generateText('hi', 'test-key', 'gemini-2.5-flash'));

        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'test-key') && !str_contains($request->url(), 'test-key'));
    }
}
