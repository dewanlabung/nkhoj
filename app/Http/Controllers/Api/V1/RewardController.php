<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\UserEngagement\UserWallet;
use App\Services\CoinRewards;
use Illuminate\Support\Facades\DB;

/** A member's own coins and invitations, for the apps. */
class RewardController extends ContentController
{
    public function show()
    {
        $user = request()->user();
        $counts = DB::table('referrals')->where('referrer_id', $user->id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return $this->one([
            'coins' => UserWallet::forUser($user->id)->coins,
            'ways'  => array_values(array_filter(CoinRewards::rules(), fn ($r) => $r['coins'] > 0)),
            'invite_url' => CoinRewards::settings()['referrals_enabled'] ? url('/register?ref=' . $user->username) : null,
            'invites' => ['rewarded' => (int) ($counts['rewarded'] ?? 0), 'waiting' => (int) ($counts['pending'] ?? 0) + (int) ($counts['review'] ?? 0)],
        ]);
    }
}
