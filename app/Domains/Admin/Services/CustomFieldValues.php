<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\CustomField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Validates and saves the values an entity (a User, for now) sends back for
 * its admin-defined custom fields. Shared by the account settings form and
 * the app API, so both apply the same rules.
 */
class CustomFieldValues
{
    /**
     * @param array<int|string, mixed> $input field_id => submitted value
     * @throws ValidationException when a mandatory field is left empty, a value is too long,
     *         or a select value isn't one of the field's options
     */
    public static function save(Model $entity, string $fieldFor, array $input): void
    {
        $errors = [];

        foreach (CustomField::activeFor($fieldFor) as $field) {
            $raw = $input[$field->id] ?? null;
            $value = is_array($raw) ? implode(',', array_filter($raw, fn ($v) => $v !== '' && $v !== null)) : trim((string) ($raw ?? ''));

            if ($field->is_mandatory && $value === '') {
                $errors["custom_fields.{$field->id}"] = "You must enter {$field->label}.";
                continue;
            }
            if ($value !== '' && mb_strlen($value) > $field->length) {
                $errors["custom_fields.{$field->id}"] = "{$field->label} can be at most {$field->length} characters.";
                continue;
            }
            if ($value !== '' && in_array($field->type, ['select', 'multiselect'], true)) {
                $options = $field->optionList();
                $chosen  = $field->type === 'multiselect' ? explode(',', $value) : [$value];
                if (array_diff($chosen, $options)) {
                    $errors["custom_fields.{$field->id}"] = "Pick a valid option for {$field->label}.";
                    continue;
                }
            }

            if ($value === '') {
                $entity->customFieldValues()->where('custom_field_id', $field->id)->delete();
                continue;
            }

            $entity->customFieldValues()->updateOrCreate(['custom_field_id' => $field->id], ['value' => $value]);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Active fields for display, each with its current ->value for this entity (empty values skipped unless $includeEmpty). */
    public static function forDisplay(Model $entity, string $fieldFor, bool $includeEmpty = false): \Illuminate\Support\Collection
    {
        $saved = method_exists($entity, 'customFieldValueMap') ? $entity->customFieldValueMap() : [];

        return CustomField::activeFor($fieldFor)
            ->where('show_in_profile', true)
            ->map(function (CustomField $field) use ($saved) {
                $field->value = $saved[$field->id] ?? null;
                return $field;
            })
            ->when(!$includeEmpty, fn ($c) => $c->filter(fn ($f) => filled($f->value)))
            ->values();
    }
}
