<?php

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guards for the Laravel 11 → 13 upgrade. CSRF checks are skipped while tests
 * run, so a wrong middleware name on the deploy webhook would only show up on
 * the live site as a 419 on every deploy. These read the route table instead.
 */
class LaravelUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_runs_on_a_supported_laravel_major(): void
    {
        $this->assertGreaterThanOrEqual(13, (int) explode('.', Application::VERSION)[0]);
    }

    public function test_the_deploy_webhook_is_excluded_from_request_forgery_protection(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'webhook/deploy');

        $this->assertNotNull($route);
        $this->assertContains(PreventRequestForgery::class, $route->excludedMiddleware());
    }

    public function test_the_deploy_webhook_still_refuses_requests_without_the_secret(): void
    {
        config(['app.deploy_secret' => 'test-secret']);

        $this->post('/webhook/deploy', ['ref' => 'refs/heads/master'])->assertUnauthorized();
        $this->withToken('wrong')->post('/webhook/deploy')->assertUnauthorized();
    }
}
