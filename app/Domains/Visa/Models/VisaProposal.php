<?php

namespace App\Domains\Visa\Models;

use Illuminate\Database\Eloquent\Model;

/** Changes suggested by the AI from an official document, waiting for a person. */
class VisaProposal extends Model
{
    protected $fillable = ['visa_code', 'source_label', 'source_url', 'items', 'status', 'created_by', 'decided_at'];

    protected $casts = ['items' => 'array', 'decided_at' => 'datetime'];
}
