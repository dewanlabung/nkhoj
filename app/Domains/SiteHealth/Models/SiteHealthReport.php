<?php

namespace App\Domains\SiteHealth\Models;

use Illuminate\Database\Eloquent\Model;

class SiteHealthReport extends Model
{
    protected $fillable = [
        'mode', 'source',
        'critical_count', 'high_count', 'medium_count', 'low_count', 'outdated_count',
        'findings', 'ai_summary', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'findings' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function totalIssues(): int
    {
        return $this->critical_count + $this->high_count + $this->medium_count + $this->low_count;
    }

    /** disabled | clean | watch | at_risk, for a simple status badge. */
    public function riskLevel(): string
    {
        return match (true) {
            $this->critical_count > 0 => 'critical',
            $this->high_count > 0 => 'high',
            $this->medium_count > 0, $this->outdated_count > 0 => 'medium',
            default => 'clean',
        };
    }
}
