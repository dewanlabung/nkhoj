<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SamajVote extends Model
{
    protected $fillable = ['samaj_proposal_id', 'user_id', 'choice'];

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(SamajProposal::class, 'samaj_proposal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
