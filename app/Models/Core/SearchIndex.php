<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;

class SearchIndex extends Model
{
    protected $table = 'search_index';

    protected $fillable = [
        'indexable_type', 'indexable_id', 'title', 'body', 'url', 'is_active', 'indexed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'indexed_at' => 'datetime',
        ];
    }
}
