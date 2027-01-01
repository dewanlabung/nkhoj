<?php

namespace App\Domains\GovInfo\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

/** Who changed what in the government information module. */
class GovActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'source_id', 'source_name', 'changes'];

    protected $casts = ['changes' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, InformationSource $source, array $changes = []): void
    {
        self::create([
            'user_id' => auth()->id(), 'action' => $action, 'source_id' => $source->id,
            'source_name' => $source->displayName(), 'changes' => $changes ?: null,
        ]);
    }
}
