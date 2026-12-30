@extends('layouts.admin')
@section('title', $type->exists ? 'Edit ' . $type->code : 'New visa')

@section('content')
@php $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800'; @endphp
<form method="POST" action="/admin/visa/types{{ $type->exists ? '/' . $type->id : '' }}" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 space-y-3">
    @csrf
    @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
    <div class="grid sm:grid-cols-4 gap-3">
        <label class="text-xs font-semibold text-gray-500">Code<input name="code" required value="{{ old('code', $type->code) }}" placeholder="E-9" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Korean name<input name="name_ko" required value="{{ old('name_ko', $type->name_ko) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Nepali name<input name="name_ne" required value="{{ old('name_ne', $type->name_ne) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Group<select name="group" class="{{ $field }}">@foreach(\App\Domains\Visa\Models\VisaType::GROUPS as $k => $v)<option value="{{ $k }}" @selected(old('group', $type->group) === $k)>{{ $v }}</option>@endforeach</select></label>
    </div>
    @foreach(['summary' => 'Summary', 'requirements' => 'Requirements (one per line)', 'documents' => 'Documents (one per line)', 'changes' => 'Visa changes (one per line)'] as $name => $label)
    <label class="block text-xs font-semibold text-gray-500">{{ $label }}<textarea name="{{ $name }}" rows="{{ $name === 'summary' ? 3 : 6 }}" class="{{ $field }}">{{ old($name, $type->{$name}) }}</textarea></label>
    @endforeach
    <div class="grid sm:grid-cols-3 gap-3">
        <label class="text-xs font-semibold text-gray-500">Official source link<input type="url" name="source_url" value="{{ old('source_url', $type->source_url) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Checked against the source on<input type="date" name="checked_on" value="{{ old('checked_on', $type->checked_on?->format('Y-m-d')) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Order<input type="number" min="0" name="sort" value="{{ old('sort', $type->sort) }}" class="{{ $field }}"></label>
    </div>
    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $type->is_active))> Visible to members</label>
    <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save</button>
    <a href="/admin/visa" class="text-sm text-gray-500 ml-2">Back</a>
</form>
@endsection
