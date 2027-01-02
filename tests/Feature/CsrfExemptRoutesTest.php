<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * withoutMiddleware() only removes a middleware from a route if the
 * excluded class name actually exists and matches (or is a superclass
 * of) what's really registered -- a typo'd or stale class name is a
 * silent no-op, so a route meant to skip CSRF keeps enforcing it.
 */
class CsrfExemptRoutesTest extends TestCase
{
    private function assertCsrfIsActuallyExempt(string $method, string $uri): void
    {
        $route = RouteFacade::getRoutes()->match(
            Request::create($uri, $method)
        );

        $resolved = app('router')->resolveMiddleware(
            $route->gatherMiddleware(),
            $route->excludedMiddleware()
        );

        foreach ($resolved as $middleware) {
            if (is_string($middleware) && class_exists($middleware)) {
                $this->assertFalse(
                    is_a($middleware, PreventRequestForgery::class, true),
                    "$uri still enforces CSRF via $middleware despite its withoutMiddleware() call."
                );
            }
        }
    }

    public function test_stripe_webhook_is_actually_csrf_exempt(): void
    {
        $this->assertCsrfIsActuallyExempt('POST', '/webhook/stripe');
    }

    public function test_deploy_webhook_is_actually_csrf_exempt(): void
    {
        $this->assertCsrfIsActuallyExempt('POST', '/webhook/deploy');
    }
}
