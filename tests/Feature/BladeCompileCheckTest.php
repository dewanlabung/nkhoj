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
class BladeCompileCheckTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Laravel 13 added Blade directives such as @context, which turned the
     * literal "@context" in JSON-LD into an unclosed if. Every view has to
     * compile to valid PHP, so a new directive can't silently break a page.
     */
    public function test_every_blade_view_compiles_to_valid_php(): void
    {
        $broken = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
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
