<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

/**
 * Categories were upgraded into Topics (see TopicController and the Topics
 * admin section); old /category/{slug} links keep working as a redirect.
 */
class CategoryController extends Controller
{
    public function show(string $slug)
    {
        return redirect("/topics/{$slug}", 301);
    }
}
