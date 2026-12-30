<?php

namespace App\Domains\Visa\Models;

use Illuminate\Database\Eloquent\Model;

class VisaType extends Model
{
    public const GROUPS = ['work' => 'रोजगार', 'study' => 'अध्ययन', 'residence' => 'बसोबास', 'invest' => 'लगानी', 'refugee' => 'शरणार्थी', 'other' => 'अन्य'];

    protected $fillable = ['code', 'name_ko', 'name_ne', 'group', 'summary', 'requirements', 'documents', 'changes', 'source_url', 'checked_on', 'is_active', 'sort'];

    protected $casts = ['checked_on' => 'date', 'is_active' => 'boolean'];

    /** @return string[] getAttribute, because $this->changes is Eloquent's own property. */
    public function lines(string $field): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->getAttribute($field)))));
    }
}
