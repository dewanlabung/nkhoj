<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Services\Hashtags;
use Illuminate\Http\Request;

class HashtagController extends Controller
{
    private const FIELDS = ['id', 'slug', 'title', 'excerpt', 'thumbnail_url', 'published_at', 'author_id'];

    public function __construct(private Hashtags $hashtags) {}

    public function index()
    {
        return response()->json($this->hashtags->withNumbers()->where('is_blocked', false)
            ->orderByDesc('followers_total')->paginate(30));
    }

    public function show(string $slug)
    {
        $tag = Tag::where('slug', $slug)->firstOrFail();

        return response()->json(['hashtag' => $tag->only('id', 'slug', 'name'),
            'posts' => Post::published()->visibleTo(auth('sanctum')->user())
                ->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id))
                ->latest('published_at')->paginate(15, self::FIELDS)]);
    }

    public function feed(Request $request)
    {
        return response()->json($this->hashtags->feed($request->user()->id)->paginate(15)
            ->through(fn ($p) => $p->only(self::FIELDS) + ['hashtags' => $p->tags->pluck('slug')]));
    }

    public function follow(Request $request, int $id)
    {
        $tag = Tag::findOrFail($id);
        if (in_array($id, $this->hashtags->followedIds($request->user()->id))) {
            $this->hashtags->unfollow($request->user()->id, $id);
            return response()->json(['following' => false]);
        }
        $error = $this->hashtags->follow($request->user()->id, $tag);

        return response()->json(['following' => !$error, 'error' => $error], $error ? 422 : 200);
    }
}
