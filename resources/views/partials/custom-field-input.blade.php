{{--
    Renders one admin-defined custom field's input (Admin > Customization > Custom Fields).
    Expects:
      $field      — a CustomField with ->value already set to its current/old value
      $inputClass — the full class string for a text/textarea/select input, to match the
                    surrounding form's look
    Optional:
      $name       — the field-array name prefix (default "custom_fields")
--}}
@php($name = $name ?? 'custom_fields')
<div>
    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">
        {{ $field->label }}@if($field->is_mandatory) <span class="text-red-500">*</span>@endif
    </label>
    @if($field->type === 'textarea')
    <textarea name="{{ $name }}[{{ $field->id }}]" rows="3" maxlength="{{ $field->length }}" placeholder="{{ $field->label }}"
        @if($field->is_mandatory) required @endif
        class="{{ $inputClass }} resize-none">{{ old("{$name}.{$field->id}", $field->value) }}</textarea>
    @elseif($field->type === 'select')
    <select name="{{ $name }}[{{ $field->id }}]" @if($field->is_mandatory) required @endif class="{{ $inputClass }}">
        <option value="">— Not set —</option>
        @foreach($field->optionList() as $opt)
        <option value="{{ $opt }}" @selected(old("{$name}.{$field->id}", $field->value) === $opt)>{{ $opt }}</option>
        @endforeach
    </select>
    @elseif($field->type === 'checkbox')
    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
        <input type="hidden" name="{{ $name }}[{{ $field->id }}]" value="">
        <input type="checkbox" name="{{ $name }}[{{ $field->id }}]" value="1" @checked(old("{$name}.{$field->id}", $field->value)) class="rounded text-brand-500 focus:ring-brand-400">
        {{ $field->description ?: 'Yes' }}
    </label>
    @elseif($field->type === 'date')
    <input type="date" name="{{ $name }}[{{ $field->id }}]" value="{{ old("{$name}.{$field->id}", $field->value) }}" @if($field->is_mandatory) required @endif
        class="{{ $inputClass }}">
    @else
    <input type="{{ $field->type === 'url' ? 'url' : 'text' }}" name="{{ $name }}[{{ $field->id }}]" value="{{ old("{$name}.{$field->id}", $field->value) }}"
        maxlength="{{ $field->length }}" placeholder="{{ $field->label }}" @if($field->is_mandatory) required @endif
        class="{{ $inputClass }}">
    @endif
    @if($field->description && $field->type !== 'checkbox')
    <p class="text-xs text-gray-400 mt-1">{{ $field->description }}</p>
    @endif
</div>
