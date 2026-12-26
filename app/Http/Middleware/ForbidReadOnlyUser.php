<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Blocks new posts/comments from accounts Spam Control marked read-only. */
class ForbidReadOnlyUser
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->user() && $request->user()->is_read_only) {
            abort(403, 'Your account is read-only while our team reviews recent activity.');
        }

        return $next($request);
    }
}
