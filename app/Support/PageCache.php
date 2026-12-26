<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PageCache
{
    /** Saving or deleting any of these changes what visitors see. */
    private const CONTENT = ['Post', 'Comment', 'Category', 'Topic', 'Tag', 'Widget', 'NavigationItem', 'Page', 'Poll'];

    /** Counters that move on every visit and must not empty the cache. */
    private const COUNTERS = ['view_count', 'views_count', 'updated_at'];

    public static function key(Request $request, array $pageKeys): string
    {
        $settings = storage_path('app/site_settings.json');
        clearstatcache(true, $settings);

        return 'guestpage:' . sha1(implode('|', [
            Cache::get('guestpage:version', 0),
            is_file($settings) ? filemtime($settings) . ':' . filesize($settings) : 0,
            $request->root(),
            $request->path(),
            json_encode($request->only($pageKeys)),
            $request->ajax() ? 'ajax' : 'page',
            app()->getLocale(),
        ]));
    }

    public static function tokenMark(): string
    {
        return '__page_token_' . substr(sha1((string) config('app.key')), 0, 16) . '__';
    }

    public static function flush(): void
    {
        Cache::forever('guestpage:version', (string) microtime(true));
    }

    public static function contentChanged(string $event, array $data): void
    {
        $model = $data[0] ?? null;
        if (!$model || !in_array(class_basename($model), self::CONTENT, true)) {
            return;
        }
        if (str_starts_with($event, 'eloquent.updated') && !array_diff(array_keys($model->getChanges()), self::COUNTERS)) {
            return;
        }
        self::flush();
    }
}
