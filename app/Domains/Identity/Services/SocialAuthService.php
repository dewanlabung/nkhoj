<?php

namespace App\Domains\Identity\Services;

use App\Models\SocialPages\SocialAccount;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class SocialAuthService
{
    public function findOrCreateUser(string $provider, SocialiteUser $socialUser): User
    {
        $social = SocialAccount::where('provider', $provider)
            ->where('provider_id', $socialUser->getId())
            ->with('user')
            ->first();

        if ($social) {
            $social->update([
                'access_token'    => $socialUser->token,
                'provider_avatar' => $socialUser->getAvatar(),
            ]);
            return $social->user;
        }

        $email = (string) $socialUser->getEmail();
        $name = ucfirst($provider);

        if ($email === '') {
            throw new SocialSignInRefused("{$name} did not share an email address. Please register with your email instead.");
        }

        $raw = method_exists($socialUser, 'getRaw') ? $socialUser->getRaw() : [];
        if (($raw['email_verified'] ?? $raw['verified_email'] ?? true) === false) {
            throw new SocialSignInRefused("Your email address is not confirmed with {$name} yet.");
        }

        $user = User::where('email', $email)->first();

        // Anyone can register an account with someone else's address, so a matching email
        // alone must not join a provider to an account that has its own password.
        if ($user && $user->password) {
            throw new SocialSignInRefused("An account with this email already exists. Sign in with your password (or reset it), then connect {$name} under Account, Linked Accounts.");
        }

        if (!$user) {
            if (app(SiteSettingsService::class)->get()['auth']['social_login_require_account'] ?? false) {
                throw new SocialSignInRefused("No account uses this email. Register first, then connect {$name}.");
            }
            if ($refusal = SignInRules::signUpRefusal($email)) {
                throw new SocialSignInRefused($refusal);
            }

            $user = User::create([
                'uuid'              => Str::uuid(),
                'name'              => $socialUser->getName() ?? $socialUser->getNickname() ?? 'User',
                'email'             => $email,
                'username'          => $this->uniqueUsername($socialUser->getNickname() ?? $socialUser->getName()),
                'avatar_url'        => $socialUser->getAvatar(),
                'role'              => 'author',
                'email_verified_at' => now(),
                'password'          => null,
            ]);
            RegistrationService::recordInvite($user);
        }

        $this->linkAccount($user, $provider, $socialUser);

        if (!$user->avatar_url && $socialUser->getAvatar()) {
            $user->update(['avatar_url' => $socialUser->getAvatar()]);
        }

        return $user;
    }

    /** Connects a provider to the member who is already signed in. */
    public function connect(User $user, string $provider, SocialiteUser $socialUser): void
    {
        $existing = SocialAccount::where('provider', $provider)->where('provider_id', $socialUser->getId())->first();

        if ($existing && $existing->user_id !== $user->id) {
            throw new SocialSignInRefused('That ' . ucfirst($provider) . ' account is already connected to another member.');
        }
        if (!$existing) {
            $this->linkAccount($user, $provider, $socialUser);
        }
    }

    public function linkAccount(User $user, string $provider, SocialiteUser $socialUser): SocialAccount
    {
        return SocialAccount::create([
            'user_id'         => $user->id,
            'provider'        => $provider,
            'provider_id'     => $socialUser->getId(),
            'provider_email'  => $socialUser->getEmail(),
            'provider_avatar' => $socialUser->getAvatar(),
            'provider_name'   => $socialUser->getName(),
            'access_token'    => $socialUser->token,
        ]);
    }

    public function uniqueUsername(?string $name): string
    {
        if (!$name) $name = 'user';
        $base = Str::slug(strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name)));
        if (!$base) $base = 'user';
        $base = substr($base, 0, 20);

        $username = $base;
        $i = 1;
        while (User::where('username', $username)->exists()) {
            $username = $base . $i++;
        }
        return $username;
    }
}
