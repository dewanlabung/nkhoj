<?php

namespace App\Domains\Identity\Services;

use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;

/** The admin's sign-up and sign-in rules, in one place so every door applies them. */
class SignInRules
{
    private static function settings(): array
    {
        return app(SiteSettingsService::class)->get()['auth'] ?? [];
    }

    /** Why a new account may not be created for this address, or null if it may. */
    public static function signUpRefusal(string $email): ?string
    {
        $auth = self::settings();

        if ($auth['disable_registration'] ?? false) {
            return 'Registration is currently disabled.';
        }

        $blocked = array_filter(array_map(
            fn ($domain) => strtolower(trim($domain)),
            preg_split('/[\s,]+/', $auth['domain_blacklist'] ?? '')
        ));
        $domain = strtolower(substr((string) strrchr($email, '@'), 1));

        return in_array($domain, $blocked, true) ? 'Registration is not allowed from this email domain.' : null;
    }

    public static function confirmationRequired(): bool
    {
        return (bool) (self::settings()['require_email_confirmation'] ?? false);
    }

    /** True while this member still has to confirm their address before signing in. */
    public static function mustConfirmEmail(User $user): bool
    {
        return self::confirmationRequired() && !$user->email_verified_at && !$user->isAdmin();
    }

    /** A provider button is offered only when it is switched on and has its keys. */
    public static function providerReady(string $provider): bool
    {
        return (self::settings()["{$provider}_login_enabled"] ?? true)
            && filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"));
    }
}
