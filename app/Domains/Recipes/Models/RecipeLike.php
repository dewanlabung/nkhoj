<?php

namespace App\Domains\Recipes\Models;

use Illuminate\Database\Eloquent\Model;

class RecipeLike extends Model
{
    protected $fillable = ['recipe_id', 'user_id'];
}
