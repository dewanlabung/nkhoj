<?php

namespace App\Services\SiteHealth;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Is the site still working?" after a repair or a deploy. A failing check
 * is what makes SiteHealthFixer and the deploy roll back.
 *
 * run() is safe inside a web request. runHttp() sends real requests through
 * the HTTP kernel in-process, so it is only used from the
 * `site-health:verify --http` command that the deploy calls in a fresh PHP
 * process after the new code is in place.
 */
class HealthCheck
{
    /** @return array{ok: bool, checks: list<array{name: string, ok: bool, detail: string}>} */
    public function run(): array
    {
        $checks = [
            $this->check('database', function () {
                DB::select('SELECT 1');

                return 'Connected';
            }),
            $this->check('cache', function () {
                $key = 'site-health:probe:'.Str::random(8);
                Cache::put($key, 'ok', 30);
                $ok = Cache::get($key) === 'ok';
                Cache::forget($key);

                return $ok ? 'Read and write work' : throw new \RuntimeException('A value written to the cache could not be read back');
            }),
            $this->check('storage', fn () => is_writable(storage_path('framework')) && is_writable(storage_path('app'))
                ? 'storage/ is writable'
                : throw new \RuntimeException('storage/app or storage/framework is not writable')),
            $this->check('settings', function () {
                $path = storage_path('app/site_settings.json');
                if (is_file($path) && ! is_array(json_decode((string) file_get_contents($path), true))) {
                    throw new \RuntimeException('storage/app/site_settings.json is not valid JSON');
                }

                return 'Saved settings load';
            }),
            $this->check('security_headers', function () {
                $response = app(SecurityHeaders::class)->handle(Request::create('/'), fn () => new Response('ok'));
                $settings = json_decode((string) @file_get_contents(storage_path('app/site_settings.json')), true) ?? [];
                $on = (bool) ($settings['security']['security_headers_enabled'] ?? false);

                if ($on && $response->headers->get('X-Content-Type-Options') !== 'nosniff') {
                    throw new \RuntimeException('Security headers are on but are missing from responses');
                }

                return $on ? 'Headers are sent' : 'Headers are off';
            }),
        ];

        return ['ok' => collect($checks)->every('ok'), 'checks' => $checks];
    }

    /** In-process requests to /health and the homepage; a 5xx or an exception fails the check. */
    public function runHttp(): array
    {
        $kernel = app(HttpKernel::class);

        $checks = collect(['/health', '/'])->map(fn ($uri) => $this->check("http $uri", function () use ($kernel, $uri) {
            $request = Request::create($uri, 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            if ($response->getStatusCode() >= 500) {
                throw new \RuntimeException("$uri answered {$response->getStatusCode()}");
            }

            return "$uri answered {$response->getStatusCode()}";
        }))->all();

        return ['ok' => collect($checks)->every('ok'), 'checks' => $checks];
    }

    private function check(string $name, \Closure $probe): array
    {
        try {
            return ['name' => $name, 'ok' => true, 'detail' => (string) $probe()];
        } catch (\Throwable $e) {
            return ['name' => $name, 'ok' => false, 'detail' => Str::limit($e->getMessage(), 300)];
        }
    }
}
