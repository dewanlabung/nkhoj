<?php

namespace App\Domains\Admin\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFieldValue extends Model
{
    protected $fillable = ['custom_field_id', 'valuable_type', 'valuable_id', 'value'];

    public function field()
    {
        return $this->belongsTo(CustomField::class, 'custom_field_id');
    }

    public function valuable()
    {
        return $this->morphTo();
    }
}
