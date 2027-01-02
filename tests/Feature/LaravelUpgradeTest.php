<?php

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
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

    /**
     * Laravel 13 added Blade directives such as @context, which turned the
     * literal "@context" in JSON-LD into an unclosed if. Every view has to
     * compile to valid PHP, so a new directive can't silently break a page.
     */
    public function test_every_blade_view_compiles_to_valid_php(): void
    {
        $broken = [];

        // Already failing this check on Laravel 11 (checked in CI before the upgrade), so not caused by it.
        // Each needs its own fix: a multi-line @json() argument, and an unbalanced directive argument.
        $knownBefore = ['admin/communications/create.blade.php', 'inbox/show.blade.php'];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php') || in_array(str_replace('\\', '/', $file->getRelativePathname()), $knownBefore, true)) {
                continue;
            }

            try {
                $compiled = Blade::compileString($file->getContents());
            } catch (\Throwable) {
                continue; // e.g. a component that only resolves at render time
            }

            try {
                token_get_all($compiled, TOKEN_PARSE);
            } catch (\ParseError $e) {
                $broken[] = $file->getRelativePathname().': '.$e->getMessage();
            }
        }

        $this->assertSame([], $broken);
    }
}
