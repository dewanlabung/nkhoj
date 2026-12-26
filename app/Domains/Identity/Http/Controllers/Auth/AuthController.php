<?php

namespace App\Domains\Identity\Http\Controllers\Auth;

use App\Domains\Identity\Services\RegistrationService;
use App\Http\Controllers\Controller;
use App\Models\LoggingAnalytics\LoginHistory;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(private RegistrationService $registration) {}

    public function showLogin()
    {
        return Auth::check() ? redirect('/dashboard') : view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        // Check domain blacklist before attempting auth
        $domain = strtolower(substr(strrchr($credentials['email'], '@'), 1));
        $blacklist = array_filter(array_map('trim', explode(',', $this->authSettings()['domain_blacklist'] ?? '')));
        if ($blacklist && in_array($domain, $blacklist, true)) {
            return back()->withErrors(['email' => 'Registration is not allowed from this email domain.']);
        }

        // Check if user is banned before auth attempt (shows reason)
        $candidate = User::where('email', $credentials['email'])->first();
        if ($candidate?->isBanned()) {
            $comment = $candidate->activeBan()?->comment;
            $message = $comment ? 'Account suspended: ' . $comment : 'Your account has been suspended.';
            return back()->withErrors(['email' => $message]);
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            $user = Auth::user();

            if ($user->two_factor_enabled) {
                session(['2fa_user_id' => $user->id, '2fa_remember' => $request->boolean('remember')]);
                Auth::logout();
                return redirect('/two-factor-challenge');
            }

            try {
                LoginHistory::record($user->id, 'email');
                \App\Models\UserEngagement\UserSession::upsertForRequest($request, $user->id);
                \App\Jobs\LoginAnomalyCheck::dispatch($user->id, $request->ip(), $request->userAgent() ?? '');
                if ($this->authSettings()['single_device_login'] ?? false) {
                    \App\Models\UserEngagement\UserSession::invalidateOtherSessions($user->id, $request->session()->getId());
                }
            } catch (\Throwable) {}

            return redirect()->intended('/dashboard');
        }

        try {
            $failedUser = User::where('email', $credentials['email'])->first();
            if ($failedUser) {
                LoginHistory::record($failedUser->id, 'email', false);
            }
        } catch (\Throwable) {}

        return back()->withErrors(['email' => 'These credentials do not match our records.']);
    }

    private function authSettings(): array
    {
        return app(SiteSettingsService::class)->get()['auth'] ?? [];
    }

    public function showRegister()
    {
        if (Auth::check()) return redirect('/dashboard');
        if ($this->authSettings()['disable_registration'] ?? false) {
            abort(403, 'Registration is currently disabled.');
        }
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $auth = $this->authSettings();
        if ($auth['disable_registration'] ?? false) {
            abort(403, 'Registration is currently disabled.');
        }

        // Domain blacklist check
        $blacklist = array_filter(array_map('trim', explode(',', $auth['domain_blacklist'] ?? '')));
        if (!empty($blacklist)) {
            $domain = substr(strrchr($request->input('email', ''), '@'), 1);
            if (in_array(strtolower($domain), array_map('strtolower', $blacklist))) {
                return back()->withErrors(['email' => 'Registration is not allowed from this email domain.'])->withInput();
            }
        }

        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'username' => 'required|string|max:50|unique:users|alpha_dash',
            'email'    => 'required|email|unique:users',
            'password' => 'required|min:8|confirmed',
            'country_code' => ['required', \Illuminate\Validation\Rule::in(array_keys(config('countries')))],
        ], ['country_code.required' => 'Please select your country.']);

        $requireConfirm = $auth['require_email_confirmation'] ?? false;
        $user = $this->registration->register($data, $requireConfirm);

        if ($requireConfirm) {
            session(['pending_verification_user_id' => $user->id]);
            return redirect('/verify-email');
        }

        Auth::login($user);
        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }
}
