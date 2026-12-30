<?php

namespace App\Domains\Visa\Models;

use Illuminate\Database\Eloquent\Model;

/** One member's own dates and goal. Private: only ever read for its owner. */
class VisaProfile extends Model
{
    protected $fillable = ['user_id', 'visa_code', 'visa_start', 'visa_end', 'contract_start', 'contract_end', 'details', 'remind', 'reminded'];

    protected $hidden = ['user_id', 'reminded'];

    protected $casts = [
        'visa_start' => 'date:Y-m-d', 'visa_end' => 'date:Y-m-d', 'contract_start' => 'date:Y-m-d', 'contract_end' => 'date:Y-m-d',
        'details' => 'encrypted:array', 'reminded' => 'array', 'remind' => 'boolean',
    ];
}
