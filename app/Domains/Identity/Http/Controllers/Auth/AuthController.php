<?php

namespace App\Domains\Identity\Http\Controllers\Auth;

use App\Services\Captcha;
use App\Services\SecurityRules;
use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Domains\Identity\Services\RegistrationService;
use App\Domains\Identity\Services\SignInRecorder;
use App\Domains\Identity\Services\SignInRules;
use App\Http\Controllers\Controller;
use App\Models\LoggingAnalytics\LoginHistory;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

        if ($locked = SecurityRules::lockoutMessage($request)) {
            return back()->withErrors(['email' => $locked]);
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            SecurityRules::signInSucceeded($request);
            $request->session()->regenerate();
            $user = Auth::user();

            if (SignInRules::mustConfirmEmail($user)) {
                Auth::logout();
                session(['pending_verification_user_id' => $user->id]);
                return redirect('/verify-email');
            }

            if ($user->two_factor_enabled) {
                session(['2fa_user_id' => $user->id, '2fa_remember' => $request->boolean('remember')]);
                Auth::logout();
                return redirect('/two-factor-challenge');
            }

            app(SignInRecorder::class)->record($user, $request, 'email');

            return redirect()->intended('/dashboard');
        }

        SecurityRules::signInFailed($request);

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
        $customFields = CustomField::activeFor('user')->where('show_in_registration', true)->values();
        // An invite link: remembered for a month in case they sign up later.
        $code = request()->query('ref');
        if (is_string($code) && preg_match('/^[A-Za-z0-9_-]{1,50}$/', $code)) {
            cookie()->queue(\App\Domains\Rewards\Services\Referrals::COOKIE, $code, 60 * 24 * 30);
        }

        return view('auth.register', compact('customFields'));
    }

    public function register(Request $request)
    {
        $auth = $this->authSettings();
        if ($auth['disable_registration'] ?? false) {
            abort(403, 'Registration is currently disabled.');
        }

        if ($refusal = SignInRules::signUpRefusal((string) $request->input('email'))) {
            return back()->withErrors(['email' => $refusal])->withInput();
        }

        Captcha::check($request);

        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'username' => 'required|string|max:50|unique:users|alpha_dash',
            'email'    => 'required|email|unique:users',
            'password' => ['required', 'confirmed', SecurityRules::password()],
            'country_code' => ['required', \Illuminate\Validation\Rule::in(array_keys(config('countries')))],
        ], ['country_code.required' => 'Please select your country.']);

        // Custom fields are checked before the account is created, so a bad value
        // never leaves a half-registered account (or a sent verification email) behind.
        $customFieldInput = $request->input('custom_fields', []);
        $customFieldErrors = CustomFieldValues::validationErrors('user', $customFieldInput);
        if ($customFieldErrors) {
            throw ValidationException::withMessages($customFieldErrors);
        }

        $requireConfirm = $auth['require_email_confirmation'] ?? false;
        $user = $this->registration->register($data, $requireConfirm);
        CustomFieldValues::apply($user, 'user', $customFieldInput);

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
