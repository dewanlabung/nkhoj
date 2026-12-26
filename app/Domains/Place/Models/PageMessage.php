<?php

namespace App\Domains\Place\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class PageMessage extends Model
{
    protected $fillable = ['page_conversation_id', 'sender_id', 'from_page', 'body'];

    protected $casts = ['from_page' => 'boolean'];

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
