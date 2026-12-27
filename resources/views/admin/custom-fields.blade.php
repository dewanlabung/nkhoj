@extends('layouts.admin')
@section('title', 'Custom Fields')

@section('content')

@if(session('success'))
<div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-400 rounded-xl px-4 py-3 text-sm mb-5">
    @foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach
</div>
@endif

@php
    $typeOptions = \App\Domains\Admin\Models\CustomField::TYPE_OPTIONS;
    $forOptions  = \App\Domains\Admin\Models\CustomField::FOR_OPTIONS;
    $forLabels   = ['user' => 'User', 'page' => 'Page', 'event' => 'Event', 'question' => 'Question', 'recipe' => 'Recipe', 'support_ticket' => 'Ticket'];
    $toField = fn ($f) => $f->only([
        'id', 'field_for', 'label', 'description', 'type', 'select_options', 'place', 'length', 'sort_order',
        'is_mandatory', 'show_in_registration', 'show_in_profile', 'show_in_search',
    ]);
@endphp

<div x-data="{ editId: null, edit: {}, openEdit(f) { this.editId = f.id; this.edit = f; } }" class="grid grid-cols-1 lg:grid-cols-5 gap-6">

    {{-- Add field form --}}
    <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden self-start">
        <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700">
            <h3 class="font-bold text-gray-900 dark:text-white text-sm">Add New Field</h3>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Create a custom field for users, pages and events.</p>
        </div>
        <form method="POST" action="/admin/custom-fields" class="p-5 space-y-4" x-data="{ type: '{{ old('type', 'text') }}' }">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Field For</label>
                <select name="field_for" class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
                    @foreach($forOptions as $opt)
                    <option value="{{ $opt }}" @selected(old('field_for') === $opt)>{{ $forLabels[$opt] }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Where you want to use this field</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Label</label>
                <input type="text" name="label" value="{{ old('label') }}" placeholder="e.g. Occupation" required
                    class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
                <p class="text-xs text-gray-400 mt-1">Also used as the field's placeholder</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Type</label>
                <select name="type" x-model="type" class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
                    @foreach($typeOptions as $opt)
                    <option value="{{ $opt }}" @selected(old('type', 'text') === $opt)>{{ ucfirst($opt) }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="type === 'select' || type === 'multiselect'" x-cloak>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Options</label>
                <textarea name="select_options" rows="4" placeholder="One option per line" class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">{{ old('select_options') }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Description</label>
                <input type="text" name="description" value="{{ old('description') }}" placeholder="Shows under the field"
                    class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Place</label>
                    <input type="text" name="place" value="{{ old('place', 'basic') }}" placeholder="basic"
                        class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Value Length</label>
                    <input type="number" name="length" value="{{ old('length', 32) }}" min="1" max="1000" required
                        class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
                </div>
            </div>
            <p class="text-xs text-gray-400 -mt-2">Default 32, max 1000 characters</p>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Order</label>
                <input type="number" name="sort_order" value="{{ old('sort_order') }}" min="0" placeholder="Added to the end if left blank"
                    class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
            </div>

            <div class="pt-2 border-t border-gray-100 dark:border-gray-700 space-y-2.5">
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Visibility</p>
                <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                    <span>Mandatory <span class="block text-xs text-gray-400 font-normal">User must fill the field</span></span>
                    <input type="checkbox" name="is_mandatory" value="1" {{ old('is_mandatory') ? 'checked' : '' }} class="rounded text-brand-500 focus:ring-brand-400">
                </label>
                <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                    <span>Show in Registration <span class="block text-xs text-gray-400 font-normal">Show when signing up or creating a page/event</span></span>
                    <input type="checkbox" name="show_in_registration" value="1" {{ old('show_in_registration') ? 'checked' : '' }} class="rounded text-brand-500 focus:ring-brand-400">
                </label>
                <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                    <span>Show on Profile <span class="block text-xs text-gray-400 font-normal">Show on the user's profile, page or event page</span></span>
                    <input type="checkbox" name="show_in_profile" value="1" {{ old('show_in_profile', true) ? 'checked' : '' }} class="rounded text-brand-500 focus:ring-brand-400">
                </label>
                <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                    <span>Show in Search <span class="block text-xs text-gray-400 font-normal">Show the field in the find people page</span></span>
                    <input type="checkbox" name="show_in_search" value="1" {{ old('show_in_search') ? 'checked' : '' }} class="rounded text-brand-500 focus:ring-brand-400">
                </label>
            </div>

            <button type="submit" class="w-full bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold py-2.5 rounded-lg transition-colors">
                Add New Field
            </button>
        </form>
    </div>

    {{-- Field list --}}
    <div class="lg:col-span-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden self-start">
        <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700">
            <h3 class="font-bold text-gray-900 dark:text-white text-sm">All Custom Fields</h3>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $fields->count() }} total · {{ $fields->where('is_active', true)->count() }} active</p>
        </div>
        <div class="divide-y divide-gray-50 dark:divide-gray-700/50">
            @forelse($fields as $f)
            <div class="px-5 py-3 flex items-center gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors">
                <span class="px-2 py-1 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 text-[11px] font-semibold rounded-md uppercase flex-shrink-0 w-14 text-center">{{ $forLabels[$f->field_for] ?? $f->field_for }}</span>
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-sm text-gray-900 dark:text-white truncate">{{ $f->label }}</p>
                    <p class="text-xs text-gray-400 dark:text-gray-500">{{ ucfirst($f->type) }} · {{ $f->place }} · order {{ $f->sort_order }}@if($f->is_mandatory) · required @endif</p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    @if($f->is_active)
                        <span class="px-2 py-0.5 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 text-xs font-semibold rounded-full">Active</span>
                    @else
                        <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 text-xs font-semibold rounded-full">Hidden</span>
                    @endif

                    <button type="button" @click="openEdit({{ json_encode($toField($f)) }})"
                        class="p-1.5 rounded-lg bg-blue-50 dark:bg-blue-900/20 text-blue-600 hover:bg-blue-100 dark:hover:bg-blue-900/40 transition" title="Edit">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>

                    {{-- Toggle --}}
                    <form method="POST" action="/admin/custom-fields/{{ $f->id }}/toggle">
                        @csrf
                        <button type="submit"
                            class="p-1.5 rounded-lg transition {{ $f->is_active ? 'bg-green-50 dark:bg-green-900/20 text-green-600 hover:bg-green-100 dark:hover:bg-green-900/40' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 hover:bg-gray-200 dark:hover:bg-gray-600' }}"
                            title="{{ $f->is_active ? 'Disable' : 'Enable' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                @if($f->is_active)
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                @endif
                            </svg>
                        </button>
                    </form>

                    {{-- Delete --}}
                    <form method="POST" action="/admin/custom-fields/{{ $f->id }}"
                          onsubmit="return confirm('Delete this field? Everyone\'s saved answers for it are deleted too.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 rounded-lg bg-red-50 dark:bg-red-900/20 text-red-500 hover:bg-red-100 dark:hover:bg-red-900/40 transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="px-5 py-10 text-center text-gray-400 dark:text-gray-500 text-sm">No fields yet. Add your first one on the left.</div>
            @endforelse
        </div>
    </div>

    {{-- Edit modal --}}
    <div x-show="editId !== null" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm overflow-y-auto py-8"
         @keydown.escape.window="editId=null">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 w-full max-w-md mx-4" @click.stop>
            <h3 class="font-bold text-gray-900 dark:text-white mb-4 text-lg">Edit Field</h3>
            <form method="POST" :action="`/admin/custom-fields/${editId}`">
                @csrf @method('PATCH')
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Field For</label>
                        <select name="field_for" x-model="edit.field_for" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                            @foreach($forOptions as $opt)
                            <option value="{{ $opt }}">{{ $forLabels[$opt] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Label</label>
                        <input type="text" name="label" x-model="edit.label" required class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Type</label>
                        <select name="type" x-model="edit.type" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                            @foreach($typeOptions as $opt)
                            <option value="{{ $opt }}">{{ ucfirst($opt) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="edit.type === 'select' || edit.type === 'multiselect'" x-cloak>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Options (one per line)</label>
                        <textarea name="select_options" x-model="edit.select_options" rows="4" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Description</label>
                        <input type="text" name="description" x-model="edit.description" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Place</label>
                            <input type="text" name="place" x-model="edit.place" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Length</label>
                            <input type="number" name="length" x-model="edit.length" min="1" max="1000" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Order</label>
                            <input type="number" name="sort_order" x-model="edit.sort_order" min="0" class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                        </div>
                    </div>
                    <div class="pt-2 border-t border-gray-100 dark:border-gray-700 space-y-2">
                        <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                            <span>Mandatory</span>
                            <input type="checkbox" name="is_mandatory" value="1" x-model="edit.is_mandatory" class="rounded text-brand-500 focus:ring-brand-400">
                        </label>
                        <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                            <span>Show in Registration</span>
                            <input type="checkbox" name="show_in_registration" value="1" x-model="edit.show_in_registration" class="rounded text-brand-500 focus:ring-brand-400">
                        </label>
                        <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                            <span>Show on Profile</span>
                            <input type="checkbox" name="show_in_profile" value="1" x-model="edit.show_in_profile" class="rounded text-brand-500 focus:ring-brand-400">
                        </label>
                        <label class="flex items-center justify-between text-sm text-gray-700 dark:text-gray-300">
                            <span>Show in Search</span>
                            <input type="checkbox" name="show_in_search" value="1" x-model="edit.show_in_search" class="rounded text-brand-500 focus:ring-brand-400">
                        </label>
                    </div>
                </div>
                <div class="flex gap-2 justify-end mt-5">
                    <button type="button" @click="editId=null"
                            class="px-4 py-2 text-sm text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700">Cancel</button>
                    <button type="submit"
                            class="px-5 py-2 text-sm bg-brand-500 text-white font-semibold rounded-lg hover:bg-brand-600">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection
