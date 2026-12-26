<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Models\Blog\Tag;

class TagController extends Controller
{
    public function show(string $slug)
    {
        if (app(\App\Services\Hashtags::class)->settings()['replace_tag_page']) {
            return redirect('/hashtags/' . rawurlencode($slug), 302);
        }

        $tag   = Tag::where('slug', $slug)->firstOrFail();
        $posts = $tag->posts()->with(['author', 'category'])
                     ->published()->latest('published_at')->paginate(12);

        return view('tags.show', compact('tag', 'posts'));
    }
}
