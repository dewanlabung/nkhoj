<?php

namespace App\Domains\Identity\Http\Controllers\Auth;

use App\Domains\Identity\Services\SignInRecorder;
use App\Domains\Identity\Services\SignInRules;
use App\Domains\Identity\Services\SocialAuthService;
use App\Domains\Identity\Services\SocialSignInRefused;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    private const ALLOWED = ['google', 'facebook'];

    public function __construct(private SocialAuthService $socialAuth) {}

    public function redirect(string $provider)
    {
        abort_unless(in_array($provider, self::ALLOWED), 404);
        abort_unless(SignInRules::providerReady($provider), 404);
        return Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider)
    {
        abort_unless(in_array($provider, self::ALLOWED), 404);
        abort_unless(SignInRules::providerReady($provider), 404);

        $signedIn = Auth::user();
        $back = $signedIn ? '/account/linked-apps' : '/login';

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (\Throwable) {
            return redirect($back)->with('error', 'OAuth login failed. Please try again.');
        }

        try {
            if ($signedIn) {
                $this->socialAuth->connect($signedIn, $provider, $socialUser);

                return redirect($back)->with('success', ucfirst($provider) . ' account connected.');
            }

            $user = $this->socialAuth->findOrCreateUser($provider, $socialUser);
        } catch (SocialSignInRefused $e) {
            return redirect($back)->with('error', $e->getMessage());
        }

        if ($user->is_banned) {
            return redirect('/login')->with('error', 'Your account has been suspended.');
        }

        // The provider does not stand in for the member's own second step.
        if ($user->two_factor_enabled) {
            session(['2fa_user_id' => $user->id, '2fa_remember' => true]);

            return redirect('/two-factor-challenge');
        }

        Auth::login($user, true);
        request()->session()->regenerate();
        app(SignInRecorder::class)->record($user, request(), $provider);

        // Social sign-up gives no country, so a brand new account is asked for it.
        if ($user->wasRecentlyCreated && !$user->country_code) {
            return redirect('/account/personal-info#country')->with('success', 'Welcome! Please select your country.');
        }

        return redirect()->intended('/dashboard');
    }
}
