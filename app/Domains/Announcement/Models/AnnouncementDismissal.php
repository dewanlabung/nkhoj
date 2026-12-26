<?php

namespace App\Domains\Announcement\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementDismissal extends Model
{
    public $timestamps = false;
    protected $fillable = ['announcement_id', 'user_id'];
    protected $casts = ['created_at' => 'datetime'];

    public function announcement()
    {
        return $this->belongsTo(Announcement::class);
    }
}
