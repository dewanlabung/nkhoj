<?php

namespace App\Domains\GovInfo\Models;

use Illuminate\Database\Eloquent\Model;

/** One notice as the source published it. Text is stored plain, never as HTML. */
class CollectedArticle extends Model
{
    public const STATUSES = ['new' => 'New', 'changed' => 'Changed', 'duplicate' => 'Duplicate'];

    protected $fillable = [
        'source_id', 'external_hash', 'url', 'url_hash', 'title', 'body', 'published_at',
        'content_hash', 'version', 'status', 'duplicate_of',
    ];

    protected $casts = ['published_at' => 'datetime'];

    public function post()
    {
        return $this->belongsTo(\App\Models\Blog\Post::class);
    }

    public function source()
    {
        return $this->belongsTo(InformationSource::class)->withTrashed();
    }

    public function versions()
    {
        return $this->hasMany(ArticleVersion::class, 'article_id');
    }
}
