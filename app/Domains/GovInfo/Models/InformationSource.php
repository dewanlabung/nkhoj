<?php

namespace App\Domains\GovInfo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A government website, feed or API that announcements are taken from. */
class InformationSource extends Model
{
    use SoftDeletes;

    public const CATEGORIES = [
        'immigration'           => 'Immigration',
        'immigration_services'  => 'Visa and residence',
        'jobs'                  => 'Job opportunities',
        'jobs_events'           => 'Job events',
        'foreign_employment'    => 'Foreign employment',
        'labor'                 => 'Labor',
        'labor_law'             => 'Labor law',
        'minimum_wage'          => 'Minimum wage',
        'law'                   => 'Law',
        'kiip'                  => 'KIIP',
        'korean_language_exam'  => 'TOPIK',
        'eps_topik'             => 'EPS-TOPIK',
        'multicultural_support' => 'Multicultural support',
        'family_services'       => 'Family services',
        'local_government'      => 'Local government',
        'public_welfare'        => 'Public welfare',
        'education'             => 'Education',
        'government_policy'     => 'Government policy',
        'society'               => 'Society',
        'open_data'             => 'Open data',
    ];

    public const ADAPTERS = [
        'rss'     => 'RSS feed',
        'atom'    => 'Atom feed',
        'api'     => 'Official API',
        'crawler' => 'Web page (crawler)',
        'manual'  => 'Checked by hand',
    ];

    public const MODES = [
        'manual'     => 'Manual review',
        'auto'       => 'Publish low-risk automatically',
        'newsletter' => 'Newsletter only',
    ];

    /** Only these may ever publish without a person approving. */
    public const AUTO_CATEGORIES = ['jobs', 'jobs_events', 'kiip', 'korean_language_exam', 'eps_topik', 'education', 'society'];

    protected $fillable = [
        'key', 'name_ko', 'name_en', 'category', 'category_id', 'source_url', 'endpoint_url', 'adapter',
        'publishing_mode', 'verification_status', 'enabled', 'auto_draft', 'poll_minutes', 'priority', 'keywords', 'notes',
    ];

    protected $casts = [
        'enabled'         => 'boolean',
        'auto_draft'      => 'boolean',
        'keywords'        => 'array',
        'last_checked_at' => 'datetime',
        'last_success_at' => 'datetime',
    ];

    public function displayName(): string
    {
        return $this->name_en ?: $this->name_ko;
    }

    /** Why this source cannot be switched on, or null if it can. */
    public function enableProblem(): ?string
    {
        return $this->adapter !== 'manual' && !$this->endpoint_url
            ? 'Add the feed, API or page address before switching this source on.'
            : null;
    }
}
