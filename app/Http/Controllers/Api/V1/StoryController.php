<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Blog\Concerns\DeletesStoryMedia;
use App\Models\Blog\Post;
use App\Models\MediaContent\Story;
use Illuminate\Http\Request;

/** Stories disappear after 24 hours. */
class StoryController extends ContentController
{
    use DeletesStoryMedia;

    public function index()
    {
        return $this->paged(Story::active()->with(['user:id,name,username,avatar_url', 'post:id,slug,title'])->latest());
    }

    public function show(int $id)
    {
        return $this->one(Story::active()->with(['user:id,name,username,avatar_url', 'post:id,slug,title'])->findOrFail($id));
    }

    public function mine(Request $request)
    {
        return $this->paged(Story::where('user_id', $request->user()->id)->latest());
    }

    public function mineShow(int $id)
    {
        $story = Story::findOrFail($id);
        $this->own($story);

        return $this->one($story);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'post_id' => 'nullable|integer',
            'media'   => 'required_without:post_id|file|mimes:jpeg,jpg,png,gif,webp,mp4,mov,webm|max:' . \App\Services\UploadRules::maxKb('max_video_size', 50),
            'caption' => 'nullable|string|max:500',
        ]);

        if (!empty($data['post_id'])) {
            $post = Post::published()->findOrFail($data['post_id']);
            abort_unless($post->isVisibleTo($request->user()), 404);
            [$url, $type, $caption] = [$post->thumbnail_url ?? '', 'image', $data['caption'] ?? $post->title];
        } else {
            $file = $request->file('media');
            $type = str_starts_with($file->getMimeType(), 'video') ? 'video' : 'image';
            $url = $type === 'video' ? '/storage/' . $file->store('stories', 'public') : $this->saveOptimizedThumbnail($file, 'stories');
            $caption = $data['caption'] ?? null;
        }

        $story = Story::create([
            'user_id' => $request->user()->id, 'post_id' => $data['post_id'] ?? null,
            'media_url' => $url, 'media_type' => $type, 'caption' => $caption, 'expires_at' => now()->addHours(24),
        ]);

        return $this->one(['id' => $story->id, 'slug' => ''], 201);
    }

    public function update(Request $request, int $id)
    {
        $story = Story::findOrFail($id);
        $this->own($story);
        $story->update($request->validate(['caption' => 'present|nullable|string|max:500']));

        return $this->one(['id' => $story->id]);
    }

    public function destroy(int $id)
    {
        $story = Story::findOrFail($id);
        $this->own($story);
        if ($story->media_url && !$story->post_id) {
            $this->deleteStoryMedia($story->media_url);
        }
        $story->delete();

        return $this->done();
    }
}
