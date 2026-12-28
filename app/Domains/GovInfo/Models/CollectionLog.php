<?php

namespace App\Domains\GovInfo\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['source_id', 'trigger', 'status', 'http_status', 'found', 'added', 'changed', 'duplicates', 'message'];
}
