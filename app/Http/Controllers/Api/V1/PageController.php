<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Place\Models\PagePost;
use App\Domains\Place\Models\SocialPage;
use App\Support\PageSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Members' public pages (businesses, communities), not the site's static pages. */
class PageController extends ContentController
{
    private const FIELDS = ['id', 'slug', 'name', 'username', 'page_type', 'bio', 'avatar_url', 'cover_url',
        'website', 'email', 'phone', 'location', 'country_code', 'followers_count', 'is_verified', 'user_id'];

    public function index(Request $request)
    {
        $query = SocialPage::where('is_active', true);
        PageSettings::sort($query, is_string($request->query('sort')) ? $request->query('sort') : null);
        if ($country = $request->query('country')) {
            $query->where('country_code', $country);
        }
        if ($s = $request->query('q')) {
            $query->where('name', 'like', "%{$s}%");
        }

        return $this->paged($query, fn (SocialPage $p) => $p->only(self::FIELDS));
    }

    public function show(string $slug)
    {
        return $this->one(SocialPage::where('slug', $slug)->where('is_active', true)->firstOrFail()->only(self::FIELDS));
    }

    public function posts(string $slug)
    {
        $page = SocialPage::where('slug', $slug)->where('is_active', true)->firstOrFail();

        return $this->paged(PagePost::where('social_page_id', $page->id)->published()->with('author:id,name,username')->latest('id'));
    }

    public function mine(Request $request)
    {
        return $this->paged(SocialPage::where('user_id', $request->user()->id)->latest('id'), fn (SocialPage $p) => $p->only(self::FIELDS));
    }

    public function mineShow(int $id)
    {
        $page = SocialPage::findOrFail($id);
        $this->own($page);

        return $this->one($page->only(self::FIELDS));
    }

    public function store(Request $request)
    {
        $data = $this->check($request, null);

        $page = SocialPage::create($data + [
            'uuid'    => Str::uuid(),
            'user_id' => $request->user()->id,
            'slug'    => $this->slug('social_pages', Str::slug($data['name']) === 'messages' ? 'messages page' : $data['name'], 'page'),
            'status'  => 'active',
        ]);

        return $this->one($page->only('id', 'slug'), 201);
    }

    public function update(Request $request, int $id)
    {
        $page = SocialPage::findOrFail($id);
        abort_unless($page->isManagedBy($request->user()), 403, 'You do not manage this page.');
        $page->update($this->check($request, $page));

        return $this->one($page->only('id', 'slug'));
    }

    public function destroy(int $id)
    {
        $page = SocialPage::findOrFail($id);
        $this->own($page);
        $page->delete();

        return $this->done();
    }

    public function storePost(Request $request, int $id)
    {
        $page = SocialPage::where('is_active', true)->findOrFail($id);
        abort_unless($page->isManagedBy($request->user()), 403, 'You do not manage this page.');

        $data = $request->validate([
            'body'      => 'required_without_all:image,video_url|nullable|string|max:5000',
            'image'     => 'nullable|image|max:4096',
            'video_url' => 'nullable|url|max:500',
        ]);

        $image = $this->image('image', 'pages');
        $video = $data['video_url'] ?? null;
        $held = \App\Services\PostApproval::holdsNew($request->user());
        $post = PagePost::create([
            'social_page_id' => $page->id, 'user_id' => $request->user()->id,
            'status' => $held ? 'pending' : 'published',
            'type' => $video ? 'video' : ($image ? 'photo' : 'text'), 'post_format' => 'standard',
            'body' => $data['body'] ?? null, 'image_url' => $image, 'video_url' => $video,
        ]);
        if (!$held && Schema::hasColumn('social_pages', 'last_post_at')) {
            $page->update(['last_post_at' => now()]);
        }

        return $this->one(['id' => $post->id, 'slug' => $page->slug, 'status' => $post->status], 201);
    }

    public function destroyPost(Request $request, int $id)
    {
        $post = PagePost::findOrFail($id);
        $page = SocialPage::findOrFail($post->social_page_id);
        abort_unless($post->user_id === $request->user()->id || $page->isManagedBy($request->user()), 403);
        $post->delete();

        return $this->done();
    }

    private function check(Request $request, ?SocialPage $page): array
    {
        $data = $request->validate([
            'name'      => ($page ? 'sometimes|' : '') . 'required|string|max:150',
            'username'  => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9._-]+$/i', Rule::unique('social_pages', 'username')->ignore($page?->id)],
            'page_type' => 'sometimes|in:business,community,nonprofit,other,public_place',
            'bio'       => 'nullable|string|max:500',
            'website'   => 'nullable|url|max:255',
            'email'     => 'nullable|email|max:255',
            'phone'     => 'nullable|string|max:50',
            'location'  => 'nullable|string|max:255',
            'country_code' => ['nullable', 'string', Rule::in(array_keys(config('countries')))],
            'avatar'    => 'nullable|image|max:4096',
            'cover'     => 'nullable|image|max:4096',
        ]);
        unset($data['avatar'], $data['cover']);

        if (!empty($data['username'])) {
            $data['username'] = strtolower($data['username']);
        }
        foreach (['avatar' => 'avatar_url', 'cover' => 'cover_url'] as $field => $column) {
            if ($url = $this->image($field, 'pages')) {
                $data[$column] = $url;
            }
        }

        return $data;
    }
}
