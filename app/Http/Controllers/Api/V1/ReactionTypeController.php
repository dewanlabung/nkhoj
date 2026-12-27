<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Blog\Models\ReactionType;

/** The reaction package people pick from on a post or a comment (admin-managed), for the apps. */
class ReactionTypeController extends ContentController
{
    public function index()
    {
        return response()->json(['data' => ReactionType::options()]);
    }
}
