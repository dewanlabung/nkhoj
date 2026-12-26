<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Changing content needs a token with "write" access and an account in good standing. */
class EnsureApiWriter
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user->is_banned) {
            return response()->json(['message' => 'Account suspended.'], 403);
        }
        if (!$user->tokenCan('write')) {
            return response()->json(['message' => 'This sign-in can only read. Please sign in again.'], 403);
        }

        return $next($request);
    }
}
