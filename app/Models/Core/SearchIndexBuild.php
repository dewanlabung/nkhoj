<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;

class SearchIndexBuild extends Model
{
    protected $table = 'search_index_builds';

    protected $fillable = [
        'status', 'total', 'indexed', 'current_type', 'current_after_id',
        'error', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at'  => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
