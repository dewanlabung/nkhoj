<?php

namespace App\Http\Controllers;

use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use App\Models\Memberships\VirtualGift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GiftController extends Controller
{
    public function wallet()
    {
        $wallet = UserWallet::forUser(auth()->id());
        $sent   = VirtualGift::where('sender_id', auth()->id())->with('recipient')->latest()->limit(20)->get();
        $received = VirtualGift::where('recipient_id', auth()->id())->with('sender')->latest()->limit(20)->get();
        $earnings = DB::table('coin_awards')->where('user_id', auth()->id())->latest('id')->limit(10)->get();
        $rules = \App\Services\CoinRewards::rules();
        $invites = DB::table('referrals as r')->join('users as u', 'u.id', '=', 'r.referred_id')->where('r.referrer_id', auth()->id())
            ->latest('r.id')->limit(20)->get(['u.name', 'r.status', 'r.coins_paid', 'r.created_at']);
        $inviteUrl = \App\Services\CoinRewards::settings()['referrals_enabled'] ? url('/register?ref=' . auth()->user()->username) : null;
        return view('gifts.wallet', compact('wallet', 'sent', 'received', 'earnings', 'rules', 'invites', 'inviteUrl'));
    }

    public function send(Request $request, User $user)
    {
        abort_if($user->id === auth()->id(), 422);

        $data = $request->validate([
            'gift_type'    => 'required|in:' . implode(',', array_keys(VirtualGift::$types)),
            'message'      => 'nullable|string|max:200',
            'context_type' => 'nullable|string|max:30',
            'context_id'   => 'nullable|integer',
        ]);

        $type   = VirtualGift::$types[$data['gift_type']];
        $wallet = UserWallet::forUser(auth()->id());

        // Taking, giving and recording the coins must all happen, or none of them.
        $gift = DB::transaction(function () use ($wallet, $type, $user, $data) {
            if (!$wallet->spend($type['coins'])) {
                return null;
            }

            UserWallet::forUser($user->id)->earn($type['coins']);

            return VirtualGift::create([
                'sender_id'    => auth()->id(),
                'recipient_id' => $user->id,
                'gift_type'    => $data['gift_type'],
                'coins'        => $type['coins'],
                'context_type' => $data['context_type'] ?? null,
                'context_id'   => $data['context_id'] ?? null,
                'message'      => $data['message'] ?? null,
            ]);
        });

        if (!$gift) {
            return response()->json(['error' => 'Insufficient coins'], 422);
        }

        return response()->json([
            'success' => true,
            'emoji'   => $type['emoji'],
            'label'   => $type['label'],
            'coins'   => $type['coins'],
            'balance' => $wallet->fresh()->coins,
        ]);
    }
}
