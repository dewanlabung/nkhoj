<?php

namespace App\Http\Controllers;

use App\Domains\Blog\Concerns\SyncsTags;
use App\Domains\Blog\Models\Category as Topic;
use App\Models\MediaContent\Reel;
use App\Models\MediaContent\ReelLike;
use App\Models\MediaContent\ReelComment;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReelController extends Controller
{
    use SavesOptimizedThumbnail;
    use SyncsTags;

    public function index()
    {
        $reels = Reel::where('is_published', true)
            ->with('user')
            ->latest()
            ->paginate(10);
        return view('reels.index', compact('reels'));
    }

    public function create()
    {
        $topics = Topic::roots()->enabled()->orderBy('sort_order')->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));
        return view('reels.create', compact('topics'));
    }

    /** @throws ValidationException */
    private function guardTopicChoice(int $topicId): void
    {
        $topic = Topic::find($topicId);
        if (!$topic || !$topic->is_active) {
            throw ValidationException::withMessages(['category_id' => 'Pick a topic that is open to new posts.']);
        }
        if (!$topic->canBePostedToBy(auth()->user())) {
            throw ValidationException::withMessages(['category_id' => 'Only ' . lcfirst($topic->whoCanPostLabel()) . ' can post in ' . $topic->name_en . '.']);
        }
        if (!$topic->allowsPostType('reel')) {
            throw ValidationException::withMessages(['category_id' => $topic->name_en . ' doesn\'t accept reels.']);
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title'       => 'nullable|string|max:200',
            'description' => 'nullable|string|max:500',
            'category_id' => 'nullable|exists:categories,id',
            'video'       => 'required|file|mimetypes:video/mp4,video/webm,video/quicktime|max:' . \App\Services\UploadRules::maxKb('max_video_size', 100),
            'thumbnail'   => 'nullable|image|max:4096',
            'tags'        => 'nullable|string',
        ]);

        if (!empty($data['category_id'])) {
            $this->guardTopicChoice((int) $data['category_id']);
        }

        $video = $request->file('video');
        $videoName = time() . '_' . Str::random(8) . '.' . $video->extension();
        $dir = public_path('uploads/reels');
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $video->move($dir, $videoName);
        $videoUrl = '/uploads/reels/' . $videoName;

        $thumbnailUrl = null;
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'reels/thumbs');
        }

        $reel = Reel::create([
            'uuid'         => Str::uuid(),
            'user_id'      => auth()->id(),
            'title'        => $data['title'] ?? null,
            'description'  => $data['description'] ?? null,
            'category_id'  => $data['category_id'] ?? null,
            'video_url'    => $videoUrl,
            'thumbnail_url'=> $thumbnailUrl,
            'is_published' => true,
        ]);

        $this->syncTagsOnto($reel, $data['tags'] ?? '', (string) ($data['description'] ?? ''));

        return redirect('/reels')->with('success', 'Reel uploaded!');
    }

    public function like(Reel $reel)
    {
        $userId = auth()->id();
        $existing = ReelLike::where('reel_id', $reel->id)->where('user_id', $userId)->first();
        if ($existing) {
            $existing->delete();
            $reel->decrement('likes_count');
            $liked = false;
        } else {
            ReelLike::create(['reel_id' => $reel->id, 'user_id' => $userId]);
            $reel->increment('likes_count');
            $liked = true;
        }
        return response()->json(['liked' => $liked, 'count' => $reel->fresh()->likes_count]);
    }

    public function comment(Request $request, Reel $reel)
    {
        $data = $request->validate(['body' => 'required|string|max:500']);
        $comment = ReelComment::create(['reel_id' => $reel->id, 'user_id' => auth()->id(), 'body' => $data['body']]);
        $reel->increment('comments_count');
        $comment->load('user');
        return response()->json([
            'id'   => $comment->id,
            'name' => $comment->user->name,
            'body' => $comment->body,
            'time' => $comment->created_at->diffForHumans(),
        ]);
    }

    public function comments(Reel $reel)
    {
        $comments = ReelComment::where('reel_id', $reel->id)->with('user')->latest()->limit(30)->get();
        return response()->json($comments->map(fn($c) => [
            'id'   => $c->id,
            'name' => $c->user->name,
            'body' => $c->body,
            'time' => $c->created_at->diffForHumans(),
        ]));
    }
}
