<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * AI Spam Guard has no member-authored content, so there is no "owner-only
 * write" surface here (no member can mark their own or anyone's account).
 * This exposes a single read: a signed-in member's own moderation status,
 * so the app can explain why posting or commenting is blocked.
 */
class SpamGuardController extends Controller
{
    public function status(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'spam_status'   => $user->spam_status,
                'is_read_only'  => (bool) $user->is_read_only,
                'is_banned'     => (bool) $user->is_banned,
            ],
        ]);
    }
}
