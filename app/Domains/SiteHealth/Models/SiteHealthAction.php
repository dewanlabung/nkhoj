<?php

namespace App\Domains\SiteHealth\Models;

use Illuminate\Database\Eloquent\Model;

/** One repair, upgrade request or rollback started from Site Health, kept as its history. */
class SiteHealthAction extends Model
{
    protected $fillable = ['action', 'tier', 'target', 'status', 'detail', 'snapshot', 'user_id'];

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }
}
