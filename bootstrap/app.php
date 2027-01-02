<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // One-click unsubscribe from mail apps; the signed address protects it.
        // search/click is a sendBeacon() ping fired on page unload, which can't carry a CSRF header.
        $middleware->preventRequestForgery(except: ['newsletter/leave/*', 'search/click']);
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'verified'      => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            'optional.auth' => \App\Http\Middleware\OptionalAuthenticate::class,
            'guest.cache'   => \App\Http\Middleware\GuestPageCache::class,
            'readonly.forbid' => \App\Http\Middleware\ForbidReadOnlyUser::class,
        ]);
        $middleware->api(append: ['throttle:settings-api']);
        $middleware->web(append: [
            \App\Http\Middleware\TrackLastSeen::class,
            \App\Http\Middleware\CheckIpBan::class,
            \App\Http\Middleware\ForbidBannedUser::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Apps get JSON errors even if they forget the Accept header.
        $exceptions->shouldRenderJsonWhen(fn (\Illuminate\Http\Request $request) => $request->is('api/*') || $request->expectsJson());

        // API clients must never see SQL, even with debug mode left on.
        $exceptions->render(function (\Illuminate\Database\QueryException $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Something went wrong on our side. Please try again.'], 500);
            }
        });
    })->create();
