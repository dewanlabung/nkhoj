<?php

namespace App\Domains\Place\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

/** One visitor's private thread with a page. */
class PageConversation extends Model
{
    protected $fillable = ['social_page_id', 'user_id', 'visitor_unread', 'page_unread', 'last_message_at'];

    protected $casts = ['last_message_at' => 'datetime'];

    public function page()
    {
        return $this->belongsTo(SocialPage::class, 'social_page_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(PageMessage::class);
    }
}
