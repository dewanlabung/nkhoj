<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Blog\Category;

class CategoryController extends ContentController
{
    public function index()
    {
        return response()->json(['data' => Category::orderBy('sort_order')->get(['id', 'name_en', 'name_ne', 'slug'])]);
    }
}
