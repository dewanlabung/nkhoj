<?php

namespace App\Services;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;

/** Admin > Security, applied. Unsaved values keep how the site behaved before. */
class SecurityRules
{
    private static function settings(): array
    {
        return app(SiteSettingsService::class)->get()['security'] ?? [];
    }

    /** The rule every newly chosen password must pass. */
    public static function password(): Password
    {
        $s = self::settings();
        $rule = Password::min((int) ($s['min_password_length'] ?? 8));

        return ($s['password_complexity'] ?? false) ? $rule->numbers()->symbols() : $rule;
    }

    private static function failureKey(Request $request): string
    {
        return 'sign-in-failures:' . sha1(strtolower((string) $request->input('email')) . '|' . $request->ip());
    }

    /** The message to show while this address is locked out from here, or null. */
    public static function lockoutMessage(Request $request): ?string
    {
        $key = self::failureKey($request);
        if (!RateLimiter::tooManyAttempts($key, (int) (self::settings()['max_login_attempts'] ?? 5))) {
            return null;
        }

        return 'Too many failed sign-in attempts. Try again in ' . (int) ceil(RateLimiter::availableIn($key) / 60) . ' minute(s).';
    }

    public static function signInFailed(Request $request): void
    {
        RateLimiter::hit(self::failureKey($request), 60 * (int) (self::settings()['lockout_time'] ?? 5));
    }

    public static function signInSucceeded(Request $request): void
    {
        RateLimiter::clear(self::failureKey($request));
    }

    public static function registerRateLimiters(): void
    {
        foreach (['login' => 10, 'comments' => 15, 'posts' => null, 'api' => null] as $name => $fallback) {
            RateLimiter::for("settings-{$name}", function (Request $request) use ($name, $fallback) {
                $limit = self::settings()['rate_limits']["{$name}_per_minute"] ?? $fallback;
                $who = $name === 'login' ? $request->ip() : ($request->user()?->id ?? $request->ip());

                return $limit ? Limit::perMinute((int) $limit)->by("{$name}|{$who}") : Limit::none();
            });
        }
    }
}
