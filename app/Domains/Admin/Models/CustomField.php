<?php

namespace App\Domains\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * An admin-defined extra field attached to a user, a page or an event
 * (see admin/shell/menu.blade.php → Customization → Custom Fields).
 * Saved values live in custom_field_values (polymorphic, see CustomFieldValue)
 * so adding a field never touches the users/social_pages/events schema.
 */
class CustomField extends Model
{
    public const FOR_OPTIONS  = ['user', 'page', 'event', 'question', 'recipe', 'support_ticket'];
    public const TYPE_OPTIONS = ['text', 'textarea', 'select', 'multiselect', 'checkbox', 'date', 'url'];

    protected $fillable = [
        'field_for', 'label', 'description', 'type', 'select_options', 'place',
        'length', 'sort_order', 'is_mandatory', 'show_in_registration',
        'show_in_profile', 'show_in_search', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_mandatory'          => 'boolean',
            'show_in_registration'  => 'boolean',
            'show_in_profile'       => 'boolean',
            'show_in_search'        => 'boolean',
            'is_active'             => 'boolean',
        ];
    }

    public function values()
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    public function scopeFor($query, string $fieldFor)
    {
        return $query->where('field_for', $fieldFor);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /** Parsed options for a select/multiselect field, one per line in select_options. */
    public function optionList(): array
    {
        if (!in_array($this->type, ['select', 'multiselect'], true) || !$this->select_options) {
            return [];
        }
        return collect(preg_split('/\r?\n/', trim($this->select_options)))->filter()->values()->all();
    }

    /** Active fields for an entity type, cached — used by forms and the app API. */
    public static function activeFor(string $fieldFor): \Illuminate\Support\Collection
    {
        return Cache::remember(self::cacheKey($fieldFor), 300, fn () => static::for($fieldFor)->active()->get());
    }

    public static function cacheKey(string $fieldFor): string
    {
        return "custom_fields.active.$fieldFor";
    }

    public static function flushCache(?string $fieldFor = null): void
    {
        foreach ($fieldFor ? [$fieldFor] : self::FOR_OPTIONS as $for) {
            Cache::forget(self::cacheKey($for));
        }
    }

    protected static function booted(): void
    {
        // Flush every "for" cache, not just the current one: field_for can change on update.
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }
}
