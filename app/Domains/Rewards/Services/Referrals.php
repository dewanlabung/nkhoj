<?php

namespace App\Domains\Rewards\Services;

use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use App\Services\CoinRewards;
use Illuminate\Support\Facades\DB;

/**
 * Invite a friend. Nothing is paid at sign-up: the new account has to be a day old, have a
 * confirmed email and have actually written something. Sign-ups that look like the same
 * person wait for an admin.
 */
class Referrals
{
    public const COOKIE = 'invited_by';
    private const MIN_AGE_HOURS = 24;
    private const EXPIRE_DAYS = 90;

    public function __construct(private CoinRewards $coins) {}

    public function record(User $newMember, ?string $code, ?string $ip): void
    {
        if (!$code || !CoinRewards::settings()['referrals_enabled']) {
            return;
        }
        $referrer = User::where('username', $code)->where('is_banned', false)->first();
        if (!$referrer || $referrer->id === $newMember->id) {
            return;
        }

        $ipHash = $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
        $note = null;
        if ($ipHash && DB::table('referrals')->where('ip_hash', $ipHash)->exists()) {
            $note = 'Another invited account signed up from the same network.';
        } elseif ($ip && DB::table('login_histories')->where('user_id', $referrer->id)->where('ip_address', $ip)->where('created_at', '>', now()->subDays(30))->exists()) {
            $note = 'Signed up from the same network as the person who invited them.';
        }

        DB::table('referrals')->insertOrIgnore([
            'referrer_id' => $referrer->id, 'referred_id' => $newMember->id, 'ip_hash' => $ipHash, 'note' => $note,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return int invitations rewarded or sent for review */
    public function settle(): int
    {
        DB::table('referrals')->where('status', 'pending')->where('created_at', '<', now()->subDays(self::EXPIRE_DAYS))
            ->update(['status' => 'rejected', 'note' => 'No activity within ' . self::EXPIRE_DAYS . ' days.', 'updated_at' => now()]);

        $handled = 0;
        $pending = DB::table('referrals as r')->join('users as u', 'u.id', '=', 'r.referred_id')
            ->where('r.status', 'pending')->where('u.is_banned', false)->whereNotNull('u.email_verified_at')
            ->where('r.created_at', '<=', now()->subHours(self::MIN_AGE_HOURS))
            ->orderBy('r.id')->get(['r.id', 'r.referred_id', 'r.note']);

        foreach ($pending as $row) {
            if (!$this->hasContributed($row->referred_id)) {
                continue;
            }
            if ($row->note) {
                DB::table('referrals')->where('id', $row->id)->update(['status' => 'review', 'updated_at' => now()]);
                $handled++;
            } elseif ($this->pay($row->id)) {
                $handled++;
            }
        }

        return $handled;
    }

    /** Pays both sides once. False when the inviter has had today's limit (it is tried again later) or cannot be paid. */
    public function pay(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $referral = DB::table('referrals')->where('id', $id)->lockForUpdate()->first();
            if (!$referral || !in_array($referral->status, ['pending', 'review'], true)) {
                return false;
            }
            $rule = CoinRewards::rules()['referral'];
            if (!$this->coins->give($referral->referrer_id, 'referral', "referral:{$id}")) {
                return false;
            }
            $welcome = $this->coins->give($referral->referred_id, 'welcome', "welcome:{$id}");
            DB::table('referrals')->where('id', $id)->update([
                'status' => 'rewarded', 'rewarded_at' => now(), 'updated_at' => now(), 'coins_paid' => $rule['coins'],
                'welcome_paid' => $welcome ? CoinRewards::rules()['welcome']['coins'] : 0,
            ]);

            return true;
        });
    }

    public function reject(int $id): bool
    {
        return (bool) DB::table('referrals')->where('id', $id)->whereIn('status', ['pending', 'review'])
            ->update(['status' => 'rejected', 'updated_at' => now()]);
    }

    /** Takes back what an invitation paid, as far as the coins are still there. */
    public function revoke(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $referral = DB::table('referrals')->where('id', $id)->lockForUpdate()->first();
            if (!$referral || $referral->status !== 'rewarded') {
                return false;
            }
            foreach ([[$referral->referrer_id, $referral->coins_paid], [$referral->referred_id, $referral->welcome_paid]] as [$userId, $paid]) {
                $wallet = UserWallet::where('user_id', $userId)->lockForUpdate()->first();
                if ($wallet && $paid > 0) {
                    $take = min($wallet->coins, $paid);
                    $wallet->update(['coins' => $wallet->coins - $take, 'total_earned' => max(0, $wallet->total_earned - $paid)]);
                }
            }
            DB::table('referrals')->where('id', $id)->update(['status' => 'revoked', 'updated_at' => now()]);

            return true;
        });
    }

    private function hasContributed(int $userId): bool
    {
        return DB::table('posts')->where('author_id', $userId)->where('status', 'published')->where('is_spam_hidden', false)->whereNull('deleted_at')->exists()
            || DB::table('comments')->where('user_id', $userId)->where('is_approved', true)->whereNull('deleted_at')->exists()
            || DB::table('questions')->where('user_id', $userId)->whereNull('deleted_at')->exists()
            || DB::table('answers')->where('user_id', $userId)->where('is_spam_hidden', false)->exists();
    }
}
