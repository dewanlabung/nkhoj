<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Samaj's vouched local-resource directory: trusted Nepali-speaking doctors, lawyers,
 * mechanics etc. Submissions are admin-moderated (status starts 'pending') and, once
 * approved, other members can vouch for one they've used too — borrowed from Nextdoor's
 * Recommendations, adapted here with an explicit moderation gate since NKHOJ's Samaj
 * membership is open enough that an unmoderated directory could get spammed.
 */
class SamajResource extends Model
{
    protected $fillable = [
        'samaj_id', 'submitted_by_id', 'category', 'name', 'phone', 'address', 'languages',
        'notes', 'status', 'approved_by_id',
    ];

    public static function categories(): array
    {
        return [
            'doctor'     => 'Doctor',
            'lawyer'     => 'Lawyer',
            'mechanic'   => 'Mechanic',
            'restaurant' => 'Restaurant',
            'grocery'    => 'Grocery',
            'other'      => 'Other',
        ];
    }

    public function samaj(): BelongsTo
    {
        return $this->belongsTo(Samaj::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    public function vouches(): HasMany
    {
        return $this->hasMany(SamajResourceVouch::class, 'resource_id');
    }

    public function vouchedBy(User $user): bool
    {
        return $this->vouches->contains('user_id', $user->id);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
