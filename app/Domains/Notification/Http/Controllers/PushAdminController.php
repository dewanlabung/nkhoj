<?php

namespace App\Domains\Notification\Http\Controllers;

use App\Domains\Admin\Http\Controllers\BaseAdminController;
use App\Domains\Notification\Services\PushQueue;
use App\Domains\Notification\Services\WebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PushAdminController extends BaseAdminController
{
    public function index(WebPush $webPush)
    {
        $this->requireAdmin();
        try {
            $webPush->keys();
            $problem = null;
        } catch (\Throwable $e) {
            $problem = $e->getMessage();
        }

        return view('admin.push.index', [
            'problem' => $problem,
            'devices' => DB::table('push_subscriptions')->count(),
            'members' => DB::table('push_subscriptions')->distinct()->count('user_id'),
            'counts'  => DB::table('push_messages')->where('created_at', '>=', now()->subDays(7))
                ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'lastRun' => Cache::get('push:last_run'),
            'topics'  => \App\Domains\Blog\Models\Category::enabled()->orderBy('name_en')->get(['id', 'name_en']),
        ]);
    }

    public function broadcast(Request $request, PushQueue $queue)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'title'    => 'required|string|max:80',
            'body'     => 'required|string|max:160',
            'url'      => ['nullable', 'string', 'max:300', 'regex:#^/(?![/\\\\])\S*$#'],
            'topic_id' => 'nullable|integer|exists:categories,id',
        ]);

        $users = empty($data['topic_id'])
            ? DB::table('push_subscriptions')->distinct()->pluck('user_id')
            : DB::table('topic_follows')->where('category_id', $data['topic_id'])->pluck('user_id');
        $queued = $queue->toUsers($users, empty($data['topic_id']) ? 'news' : 'topics', $data['title'], $data['body'], $data['url'] ?? '/');

        return back()->with('success', "Queued for {$queued} " . ($queued === 1 ? 'device' : 'devices') . '.');
    }
}
