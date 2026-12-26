<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Badge extends Model
{
    public const SHAPES = [
        'circle'   => 'M16 1a15 15 0 1 1 0 30a15 15 0 1 1 0-30z',
        'squircle' => 'M16 1C29 1 31 3 31 16S29 31 16 31S1 29 1 16S3 1 16 1z',
        'shield'   => 'M16 1l14 4v10c0 8-6 13-14 16C8 28 2 23 2 15V5z',
        'hexagon'  => 'M16 1l13 7.5v15L16 31L3 23.500v-15z',
        'rosette'  => 'M16 1l4 3.4 5.200-.2 1.400 5 4.400 2.900-1.800 4.900 1.800 4.900-4.400 2.900-1.400 5-5.200-.2L16 31l-4-3.400-5.200.2-1.400-5L1 19.900 2.8 15 1 10.100l4.400-2.900 1.400-5 5.200.2z',
        'none'     => '',
    ];
    public const FINISHES = ['solid', 'soft', 'outline', 'gradient'];

    protected $fillable = [
        'name', 'name_ne', 'color', 'icon', 'is_active', 'sort_order',
        'description', 'how_to_get', 'category', 'shape', 'finish', 'color2', 'image_path',
        'rules', 'rule_match', 'keep_earned', 'levels', 'requestable', 'request_hint',
        'price_coins', 'duration_days', 'notify_award', 'notify_removal',
        'award_message', 'removal_message', 'always_show', 'is_surprise',
    ];

    protected $casts = [
        'is_active' => 'boolean', 'keep_earned' => 'boolean', 'requestable' => 'boolean',
        'notify_award' => 'boolean', 'notify_removal' => 'boolean',
        'always_show' => 'boolean', 'is_surprise' => 'boolean',
        'rules' => 'array', 'levels' => 'array',
    ];

    public function holders() { return $this->hasMany(UserBadge::class); }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** Level is 1-based; 0 means the badge has no levels. */
    public function levelName(int $level): ?string
    {
        return $level > 0 ? ($this->levels[$level - 1]['name'] ?? null) : null;
    }

    public function levelColor(int $level): string
    {
        return ($level > 0 ? ($this->levels[$level - 1]['color'] ?? null) : null) ?: $this->color;
    }

    /** Staff badges and badges tied to a role or plan are never sold. */
    public function isSellable(): bool
    {
        return $this->price_coins > 0 && !$this->always_show
            && !collect($this->rules)->contains(fn ($r) => in_array($r['metric'], ['role', 'pro_member'], true));
    }
}
