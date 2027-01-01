<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** The captcha from Admin > Security, on the website's public forms. */
class Captcha
{
    /** The saved settings when the captcha is switched on and has both keys, otherwise null. */
    public static function config(): ?array
    {
        $c = app(SiteSettingsService::class)->get()['captcha'] ?? [];

        return ($c['enabled'] ?? false) && filled($c['site_key'] ?? null) && filled($c['secret'] ?? null) ? $c : null;
    }

    /** @throws ValidationException when the captcha is on and was not solved */
    public static function check(Request $request): void
    {
        if (!$c = self::config()) {
            return;
        }

        $recaptcha = ($c['provider'] ?? 'turnstile') === 'recaptcha';
        $token = (string) $request->input($recaptcha ? 'g-recaptcha-response' : 'cf-turnstile-response');
        $passed = false;

        if ($token !== '') {
            try {
                $passed = (bool) Http::asForm()->timeout(8)->post(
                    $recaptcha ? 'https://www.google.com/recaptcha/api/siteverify' : 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                    ['secret' => $c['secret'], 'response' => $token, 'remoteip' => $request->ip()]
                )->json('success');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (!$passed) {
            throw ValidationException::withMessages(['captcha' => 'Please complete the captcha and try again.']);
        }
    }
}
