<?php

namespace App\Domains\Notification\Http\Controllers;

use App\Domains\Notification\Services\PushQueue;
use App\Domains\Notification\Services\WebPush;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PushController extends Controller
{
    private const MAX_DEVICES = 10;

    public function key(WebPush $webPush)
    {
        return response()->json(['key' => $webPush->keys()['public']]);
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'endpoint'    => ['required', 'string', 'max:2000', fn ($a, $v, $fail) => WebPush::allowedEndpoint($v) ?: $fail('This browser\'s push service is not supported.')],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}=?$/'],
            'keys.auth'   => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}(==)?$/'],
        ]);

        $hash = hash('sha256', $data['endpoint']);
        // A shared phone belongs to whoever switched alerts on last.
        DB::table('push_subscriptions')->updateOrInsert(['endpoint_hash' => $hash], [
            'user_id' => auth()->id(), 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $keep = DB::table('push_subscriptions')->where('user_id', auth()->id())->orderByDesc('updated_at')->orderByDesc('id')->limit(self::MAX_DEVICES)->pluck('id');
        DB::table('push_subscriptions')->where('user_id', auth()->id())->whereNotIn('id', $keep)->delete();

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string|max:2000']);
        DB::table('push_subscriptions')->where('endpoint_hash', hash('sha256', $data['endpoint']))->where('user_id', auth()->id())->delete();

        return response()->json(['ok' => true]);
    }

    public function test(PushQueue $queue)
    {
        $queued = $queue->toUsers([auth()->id()], 'activity', config('app.name'), 'Alerts are working on this account.', '/account/notifications');

        return response()->json(['queued' => $queued]);
    }

    public function preferences(Request $request)
    {
        foreach (array_keys(PushQueue::KINDS) as $kind) {
            DB::table('notification_preferences')->updateOrInsert(
                ['user_id' => auth()->id(), 'type' => "push_{$kind}"],
                ['push' => $request->boolean($kind), 'in_app' => true, 'email' => false, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        return back()->with('success', 'Alert choices saved.');
    }
}
