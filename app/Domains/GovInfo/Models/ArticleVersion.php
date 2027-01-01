<?php

namespace App\Domains\GovInfo\Models;

use Illuminate\Database\Eloquent\Model;

class ArticleVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['article_id', 'version', 'title', 'body', 'content_hash'];
}
