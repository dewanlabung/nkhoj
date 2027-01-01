<?php

namespace App\Domains\Identity\Http\Controllers\Api\V1;

use App\Domains\Identity\Services\SignInRules;
use App\Domains\Identity\Services\AccountRecoveryService;
use App\Domains\Identity\Services\RegistrationService;
use App\Domains\Identity\Services\TwoFactorService;
use App\Services\SecurityRules;
use App\Http\Controllers\Controller;
use App\Models\UserEngagement\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private RegistrationService $registration) {}

    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'username' => 'required|string|max:50|unique:users|alpha_dash',
            'email'    => 'required|email|unique:users',
            'password' => ['required', 'string', 'confirmed', SecurityRules::password()],
            'device_name' => 'required|string|max:80',
        ]);

        if ($refusal = SignInRules::signUpRefusal($data['email'])) {
            return response()->json(['error' => $refusal], 403);
        }

        if (SignInRules::confirmationRequired()) {
            $this->registration->register($data, true);

            return response()->json([
                'verification_required' => true,
                'message' => 'Check your email to confirm your account, then sign in.',
            ], 201);
        }

        $user  = $this->registration->register($data);
        $token = $user->createToken($data['device_name'], ['read', 'write']);

        return response()->json([
            'token'      => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user'       => $this->userPayload($user),
        ], 201);
    }

    public function token(Request $request)
    {
        $data = $request->validate([
            'email'       => 'required|email',
            'password'    => 'required|string',
            'device_name' => 'required|string|max:80',
            'scopes'      => 'nullable|array',
            'scopes.*'    => 'in:read,write,notifications',
            'code'        => 'nullable|string|max:32',
        ]);

        if ($locked = SecurityRules::lockoutMessage($request)) {
            return response()->json(['error' => $locked], 429);
        }

        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            SecurityRules::signInFailed($request);

            return response()->json(['error' => 'Invalid credentials'], 401);
        }

        if ($user->is_banned) {
            return response()->json(['error' => 'Account suspended'], 403);
        }

        if (SignInRules::mustConfirmEmail($user)) {
            return response()->json(['error' => 'Confirm your email address before signing in. Sign in on the website to get a new message.', 'verification_required' => true], 403);
        }

        // A password alone must not sign in an account protected by two-factor authentication.
        if ($user->two_factor_enabled) {
            $code = trim($data['code'] ?? '');
            $twoFactor = app(TwoFactorService::class);
            if ($code === '' || !($twoFactor->verifyChallenge($user, $code) || $twoFactor->useRecoveryCode($user, $code))) {
                if ($code !== '') {
                    SecurityRules::signInFailed($request);
                }

                return response()->json([
                    'error' => $code === '' ? 'Enter your two-factor code' : 'Invalid two-factor code',
                    'two_factor_required' => true,
                ], 401);
            }
        }

        SecurityRules::signInSucceeded($request);
        $token = $user->createToken($data['device_name'], $data['scopes'] ?? ['read', 'write']);

        return response()->json([
            'token'      => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user'       => $this->userPayload($user),
        ]);
    }

    /** Emails the same reset link the website uses. The reply never says whether the account exists. */
    public function forgotPassword(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate(['login' => 'required|string|max:200']);

        try {
            $recovery->sendPasswordResetLink($data['login']);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['message' => 'If an account matches, we have emailed a password reset link. It works for one hour.']);
    }

    public function revoke(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Token revoked']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        return response()->json([
            ...$this->userPayload($user),
            'bio'        => $user->bio,
            'website'    => $user->website,
            'created_at' => $user->created_at,
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'username'   => $user->username,
            'avatar_url' => $user->avatar_url,
            'email'      => $user->email,
            'role'       => $user->role,
        ];
    }
}
