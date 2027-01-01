<?php

namespace App\Domains\Recipes\Models;

use App\Domains\Blog\Models\Category;
use Illuminate\Database\Eloquent\Model;

class AiRecipeTopic extends Model
{
    protected $fillable = [
        'keyword', 'instructions', 'cuisine_type', 'language', 'category_id',
        'frequency', 'is_active', 'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active'   => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /** Same cadence rules as AiPostTopic. */
    public function isDueToday(): bool
    {
        if ($this->frequency === 'manual') return false;
        if (is_null($this->last_run_at)) return true;
        if ($this->frequency === 'daily') return $this->last_run_at->isYesterday() || $this->last_run_at->lt(now()->startOfDay());
        if ($this->frequency === 'weekly') return $this->last_run_at->lt(now()->subWeek());
        return false;
    }
}
