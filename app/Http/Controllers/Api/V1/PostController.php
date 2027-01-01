<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Blog\Post;
use App\Domains\Blog\Concerns\SavesPostContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class PostController extends ContentController
{
    use SavesPostContent;

    public function index(Request $request)
    {
        $query = Post::published()
            // Not every install has the column; without it every published post is public.
            ->when(Schema::hasColumn('posts', 'visibility'), fn ($q) => $q->where(fn ($w) => $w->whereNull('visibility')->orWhere('visibility', 'public')))
            ->visibleTo($request->user())
            ->with('author:id,name,username')
            ->select('id', 'title', 'slug', 'excerpt', 'thumbnail_url', 'view_count', 'author_id', 'published_at');

        if ($s = $request->query('q')) {
            $query->where(fn($q) => $q->where('title', 'like', "%{$s}%")->orWhere('excerpt', 'like', "%{$s}%"));
        }
        if ($cat = $request->query('category')) {
            $query->whereHas('category', fn($q) => $q->where('slug', $cat));
        }

        $posts = $query->latest('published_at')->paginate(20)->withQueryString();

        return response()->json([
            'data' => $posts->items(),
            'meta' => [
                'current_page' => $posts->currentPage(),
                'last_page'    => $posts->lastPage(),
                'per_page'     => $posts->perPage(),
                'total'        => $posts->total(),
            ],
        ]);
    }

    public function show(string $slug)
    {
        $post = Post::where('slug', $slug)->published()
            ->with(['author:id,name,username', 'category:id,name_en,name_ne,slug', 'tags:id,slug,name_en,name_ne'])
            ->firstOrFail();

        // The same limits as the website: private and members posts, and the Pro lock.
        $viewer = auth('sanctum')->user();
        $isAuthor = $viewer && $viewer->id === $post->author_id;
        abort_if(!$isAuthor && $post->visibility === 'private', 404);
        abort_unless($post->isVisibleTo($viewer), 404);
        $locked = !$isAuthor && (($post->is_pro && !$viewer?->hasPro()) || ($post->visibility === 'members' && !$viewer));
        if ($locked) {
            $post->setAttribute('body', []);
        }

        return $this->one($post->toArray() + ['locked' => $locked]);
    }

    public function mine(Request $request)
    {
        return $this->paged(Post::withoutBody()->where('author_id', $request->user()->id)->latest('id'));
    }

    public function mineShow(Request $request, int $id)
    {
        $post = Post::with('tags:id,slug,name_en,name_ne')->findOrFail($id);
        $this->own($post, 'author_id');

        return $this->one($post);
    }

    public function store(Request $request)
    {
        $data = $this->check($request, true);
        $status = $data['status'] ?? 'published';
        if (\App\Services\PostApproval::mustHold($request->user(), $status)) {
            $status = 'draft';
        }

        $post = Post::create([
            'uuid'          => \Illuminate\Support\Str::uuid(),
            'author_id'     => $request->user()->id,
            'category_id'   => $data['category_id'],
            'slug'          => $this->slug('posts', $data['title'], 'post'),
            'title'         => $data['title'],
            'excerpt'       => $data['excerpt'] ?? null,
            'body'          => $this->textToBlocks($data['body'] ?? '', $request->user()->isEditor()),
            'status'        => $status,
            'post_format'   => 'article',
            'thumbnail_url' => $this->image('thumbnail', 'posts'),
            'published_at'  => $status === 'published' ? now() : null,
        ]);
        $this->syncTags($post, $data['tags'] ?? '');
        if ($status === 'published') {
            $this->notifyFollowersOfNewPost($post);
        }

        return $this->one($post->only('id', 'slug', 'status'), 201);
    }

    public function update(Request $request, int $id)
    {
        $post = Post::findOrFail($id);
        $this->own($post, 'author_id');
        $data = $this->check($request, false);

        $changes = array_intersect_key($data, array_flip(['title', 'excerpt', 'category_id', 'status']));
        if (array_key_exists('body', $data)) {
            $changes['body'] = $this->textToBlocks($data['body'] ?? '', $request->user()->isEditor());
        }
        if ($url = $this->image('thumbnail', 'posts')) {
            $changes['thumbnail_url'] = $url;
        }
        if (($changes['status'] ?? null) === 'published' && !$post->published_at) {
            $changes['published_at'] = now();
        }
        if (\App\Services\PostApproval::mustHold($request->user(), $changes['status'] ?? $post->status, $post)) {
            $changes['status'] = 'draft';
            if (!$post->published_at) {
                unset($changes['published_at']);
            }
        }
        $wasDraft = $post->status !== 'published';
        $post->update($changes);

        // Without a "tags" field the current tags stay; new #words are still picked up.
        $this->syncTags($post, $request->has('tags') ? (string) $data['tags'] : $post->tags()->pluck('name_en')->implode(','));
        if ($wasDraft && $post->status === 'published' && $post->author_id === $request->user()->id) {
            $this->notifyFollowersOfNewPost($post);
        }

        return $this->one($post->only('id', 'slug', 'status'));
    }

    public function destroy(int $id)
    {
        $post = Post::findOrFail($id);
        $this->own($post, 'author_id');
        $post->delete();

        return $this->done();
    }

    private function check(Request $request, bool $new): array
    {
        $required = $new ? 'required' : 'sometimes|required';

        return $request->validate([
            'title'       => "{$required}|string|max:300",
            'category_id' => "{$required}|exists:categories,id",
            'body'        => 'nullable|string|max:100000',
            'excerpt'     => 'nullable|string|max:1000',
            'tags'        => 'nullable|string|max:500',
            'status'      => ['sometimes', Rule::in(['draft', 'published'])],
            'thumbnail'   => 'nullable|image|max:4096',
        ]);
    }
}
