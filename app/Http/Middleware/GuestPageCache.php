<?php

namespace App\Http\Middleware;

use App\Support\PageCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a copy of public pages for signed-out visitors. Each visitor still gets
 * their own session and form token, and post views are still counted.
 */
class GuestPageCache
{
    /** Query keys that change the page. Any other key, apart from tracking tags, skips the cache. */
    private const PAGE_KEYS = ['page', 'ajax', 'topic'];

    public function handle(Request $request, Closure $next): mixed
    {
        $seconds = (int) config('app.page_cache_seconds');
        if ($seconds <= 0 || !$this->shareable($request)) {
            return $next($request);
        }

        $key = PageCache::key($request, self::PAGE_KEYS);
        $hit = Cache::get($key);

        if ($hit !== null) {
            $this->countView($hit['view']);

            return response(str_replace(PageCache::tokenMark(), csrf_token(), $hit['html']))
                ->header('Content-Type', 'text/html; charset=UTF-8')
                ->header('X-Page-Cache', 'HIT');
        }

        $response = $next($request);

        // A link with tracking tags may be echoed into the page, so such a copy is never stored.
        $tagged = array_diff(array_keys($request->query()), self::PAGE_KEYS) !== [];

        if (!$tagged && !$request->attributes->get('page_cache_skip') && $response instanceof Response && $response->getStatusCode() === 200
            && $response->headers->getCookies() === [] && !auth()->check()) {
            Cache::put($key, [
                'html' => str_replace(csrf_token(), PageCache::tokenMark(), $response->getContent()),
                'view' => $request->attributes->get('page_cache_view'),
            ], $seconds);
            $response->headers->set('X-Page-Cache', 'MISS');
        }

        return $response;
    }

    private function shareable(Request $request): bool
    {
        if (!$request->isMethod('GET') || auth()->check() || $request->expectsJson()) {
            return false;
        }

        foreach ($request->query() as $name => $value) {
            $tracking = str_starts_with($name, 'utm_') || in_array($name, ['fbclid', 'gclid'], true);
            // A topic is a short slug; page numbers and flags are shorter still.
            $valid = is_string($value)
                && preg_match($name === 'topic' ? '/^[\p{L}\p{M}\p{N}_-]{1,80}$/u' : '/^\d{1,3}$/', $value);
            if (!$tracking && (!in_array($name, self::PAGE_KEYS, true) || !$valid)) {
                return false;
            }
        }

        // A visitor who closed an announcement must not be shown a copy that still has it.
        if ($request->cookies->has(\App\Domains\Announcement\Services\AnnouncementService::GUEST_COOKIE)) {
            return false;
        }

        // One-off messages and re-filled form fields belong to a single visitor.
        $session = $request->session();

        return !$session->has('errors') && !$session->has('_old_input')
            && !$session->get('_flash.old') && !$session->get('_flash.new');
    }

    private function countView(?array $view): void
    {
        if (!$view) {
            return;
        }
        try {
            DB::table($view[0])->where('id', $view[1])->increment('view_count');
            \App\Models\LoggingAnalytics\DailyAnalytic::incrementPageView();
        } catch (\Throwable) {
        }
    }
}
