<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\CustomField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Validates and saves the values an entity (a User, a SocialPage, an Event, ...) sends
 * back for its admin-defined custom fields. Shared by account/page/event forms, the
 * registration form and the app API, so they all apply the same rules.
 */
class CustomFieldValues
{
    private static function normalize(mixed $raw): string
    {
        return is_array($raw)
            ? implode(',', array_filter($raw, fn ($v) => $v !== '' && $v !== null))
            : trim((string) ($raw ?? ''));
    }

    /**
     * @param array<int|string, mixed> $input field_id => submitted value
     * @return array<string, string> validation messages, keyed "custom_fields.{id}"; empty when all valid
     */
    public static function validationErrors(string $fieldFor, array $input): array
    {
        $errors = [];

        foreach (CustomField::activeFor($fieldFor) as $field) {
            $value = self::normalize($input[$field->id] ?? null);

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
                }
            }
        }

        return $errors;
    }

    /**
     * Writes the values without re-validating. Call validationErrors() first when the
     * entity doesn't exist yet (e.g. creating a page or event), so a bad value is caught
     * before the entity is persisted, not after.
     *
     * @param array<int|string, mixed> $input field_id => submitted value
     */
    public static function apply(Model $entity, string $fieldFor, array $input): void
    {
        foreach (CustomField::activeFor($fieldFor) as $field) {
            $value = self::normalize($input[$field->id] ?? null);

            if ($value === '') {
                $entity->customFieldValues()->where('custom_field_id', $field->id)->delete();
                continue;
            }

            $entity->customFieldValues()->updateOrCreate(['custom_field_id' => $field->id], ['value' => $value]);
        }
    }

    /**
     * @param array<int|string, mixed> $input field_id => submitted value
     * @throws ValidationException when a mandatory field is left empty, a value is too long,
     *         or a select value isn't one of the field's options
     */
    public static function save(Model $entity, string $fieldFor, array $input): void
    {
        $errors = self::validationErrors($fieldFor, $input);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        self::apply($entity, $fieldFor, $input);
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
