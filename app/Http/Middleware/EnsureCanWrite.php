<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureCanWrite
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user->is_banned) {
            return response()->json(['error' => 'Account suspended'], 403);
        }
        if (!$user->tokenCan('write')) {
            return response()->json(['error' => 'This sign-in is read-only'], 403);
        }

        return $next($request);
    }
}
