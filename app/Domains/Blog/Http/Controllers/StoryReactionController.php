<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Domains\Blog\Models\ReactionType;
use App\Domains\Blog\Models\Story;
use App\Domains\Blog\Models\StoryReaction;
use Illuminate\Http\Request;

class StoryReactionController extends Controller
{
    public function store(Request $request, int $storyId)
    {
        $story = Story::findOrFail($storyId);
        abort_if($story->isExpired() && !$story->highlights()->exists(), 404);

        $keys = ReactionType::activeKeys();
        $emoji = in_array($request->emoji, $keys, true) ? $request->emoji : ($keys[0] ?? 'heart');

        if (auth()->check()) {
            $existing = StoryReaction::where('story_id', $storyId)->where('user_id', auth()->id())->first();
            if ($existing) {
                if ($existing->emoji === $emoji) {
                    $existing->delete();
                    $action = 'removed';
                } else {
                    $existing->update(['emoji' => $emoji]);
                    $action = 'changed';
                }
            } else {
                StoryReaction::create(['story_id' => $storyId, 'user_id' => auth()->id(), 'emoji' => $emoji]);
                $action = 'added';
            }
        } else {
            $key = 'guest_' . md5($request->ip() . $request->userAgent());
            $existing = StoryReaction::where('story_id', $storyId)->where('session_key', $key)->first();
            if ($existing) {
                $existing->emoji === $emoji ? $existing->delete() : $existing->update(['emoji' => $emoji]);
                $action = 'toggled';
            } else {
                StoryReaction::create(['story_id' => $storyId, 'session_key' => $key, 'emoji' => $emoji]);
                $action = 'added';
            }
        }

        $counts = StoryReaction::where('story_id', $storyId)
            ->selectRaw('emoji, count(*) as total')
            ->groupBy('emoji')
            ->pluck('total', 'emoji');

        return response()->json(['action' => $action, 'counts' => $counts]);
    }
}
