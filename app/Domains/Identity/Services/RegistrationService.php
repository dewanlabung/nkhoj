<?php

namespace App\Domains\Identity\Services;

use App\Events\UserCreated;
use App\Mail\EmailVerificationLinkMail;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class RegistrationService
{
    public function register(array $data, bool $requireEmailConfirmation = false): User
    {
        $user = User::create([
            'uuid'              => Str::uuid(),
            'name'              => $data['name'],
            'username'          => $data['username'],
            'email'             => $data['email'],
            'password'          => Hash::make($data['password']),
            'role'              => 'author',
            'country_code'      => $data['country_code'] ?? null,
            'email_verified_at' => $requireEmailConfirmation ? null : now(),
        ]);

        event(new UserCreated($user, $data));
        self::recordInvite($user);

        if ($requireEmailConfirmation) {
            $method = app(SiteSettingsService::class)->get()['auth']['email_verification_method'] ?? 'both';

            if (in_array($method, ['both', 'otp_only'])) {
                event(new Registered($user)); // triggers sendEmailVerificationNotification → OTP
            }

            if (in_array($method, ['both', 'link_only'])) {
                $url = URL::temporarySignedRoute(
                    'verify-email.link',
                    now()->addHours(24),
                    ['id' => $user->id, 'hash' => sha1($user->email)]
                );
                Mail::to($user->email)->send(new EmailVerificationLinkMail($user, $url));
            }
        }

        return $user;
    }

    public static function recordInvite(User $user): void
    {
        try {
            $code = request()->cookie(\App\Domains\Rewards\Services\Referrals::COOKIE);
            app(\App\Domains\Rewards\Services\Referrals::class)->record($user, is_string($code) ? $code : null, request()->ip());
        } catch (\Throwable $e) {
            report($e); // sign-up must never fail because of an invitation
        }
    }
}
