<?php

namespace App\Domains\Identity\Services;

use App\Jobs\LoginAnomalyCheck;
use App\Models\LoggingAnalytics\LoginHistory;
use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserSession;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;

/** What follows every successful web sign-in: history, session list, alert, one-device rule. */
class SignInRecorder
{
    public function record(User $user, Request $request, string $method): void
    {
        try {
            LoginHistory::record($user->id, $method);
            UserSession::upsertForRequest($request, $user->id);
            LoginAnomalyCheck::dispatch($user->id, $request->ip(), $request->userAgent() ?? '');

            if (app(SiteSettingsService::class)->get()['auth']['single_device_login'] ?? false) {
                UserSession::invalidateOtherSessions($user->id, $request->session()->getId());
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
