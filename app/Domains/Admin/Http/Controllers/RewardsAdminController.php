<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Rewards\Services\Referrals;
use App\Services\CoinRewards;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RewardsAdminController extends BaseAdminController
{
    public function index(Request $request)
    {
        $this->requireAdmin();
        $status = in_array($request->query('status'), ['pending', 'review', 'rewarded', 'rejected', 'revoked'], true) ? $request->query('status') : null;

        return view('admin.rewards.index', [
            'settings'  => CoinRewards::settings(),
            'rules'     => CoinRewards::rules(),
            'status'    => $status,
            'counts'    => DB::table('referrals')->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'paidWeek'  => DB::table('coin_awards')->where('created_at', '>=', now()->subDays(7))->sum('coins'),
            'top'       => DB::table('coin_awards as a')->join('users as u', 'u.id', '=', 'a.user_id')->where('a.created_at', '>=', now()->subDays(7))
                ->groupBy('u.id', 'u.name', 'u.username')->orderByDesc('coins')->limit(10)->get(['u.name', 'u.username', DB::raw('SUM(a.coins) as coins')]),
            'referrals' => DB::table('referrals as r')->join('users as a', 'a.id', '=', 'r.referrer_id')->join('users as b', 'b.id', '=', 'r.referred_id')
                ->when($status, fn ($q) => $q->where('r.status', $status))->orderByDesc('r.id')
                ->select('r.*', 'a.username as referrer', 'b.username as referred')->paginate(20)->withQueryString(),
        ]);
    }

    public function save(Request $request, SiteSettingsService $settings)
    {
        $this->requireAdmin();
        $rules = ['referrals_enabled' => 'nullable|boolean'];
        foreach (array_keys(CoinRewards::rules()) as $reason) {
            $rules["rules.{$reason}.coins"] = 'required|integer|min:0|max:1000';
            $rules["rules.{$reason}.daily"] = 'required|integer|min:0|max:1000';
        }
        $data = $request->validate($rules);

        $settings->merge(['rewards' => [
            'referrals_enabled' => $request->boolean('referrals_enabled'),
            'rules' => array_map(fn ($r) => ['coins' => (int) $r['coins'], 'daily' => (int) $r['daily']], $data['rules']),
        ]]);

        return back()->with('success', 'Reward rules saved.');
    }

    public function decide(int $id, string $action, Referrals $referrals)
    {
        $this->requireAdmin();
        $done = match ($action) {
            'approve' => $referrals->pay($id),
            'reject'  => $referrals->reject($id),
            'revoke'  => $referrals->revoke($id),
        };

        return back()->with($done ? 'success' : 'error', $done ? 'Done.' : 'That could not be done (already decided, or today\'s limit is reached).');
    }
}
