@extends('layouts.admin')
@section('title', $source->exists ? 'Edit source' : 'Add source')

@section('content')
@php
    use App\Domains\GovInfo\Models\InformationSource as Source;
    $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800';
    $label = 'block text-xs font-semibold text-gray-600 dark:text-gray-300';
@endphp
<form method="POST" action="/admin/gov-sources{{ $source->exists ? '/' . $source->id : '' }}" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 sm:p-6 space-y-4">
    @csrf
    @if($source->exists) @method('PUT') @endif
    @if($errors->any())<ul role="alert" class="bg-red-50 text-red-700 rounded-lg px-4 py-3 text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif

    <div class="grid md:grid-cols-2 gap-4">
        <label class="{{ $label }}">Name (Korean) *<input name="name_ko" required maxlength="200" value="{{ old('name_ko', $source->name_ko) }}" class="{{ $field }}"></label>
        <label class="{{ $label }}">Name (English)<input name="name_en" maxlength="200" value="{{ old('name_en', $source->name_en) }}" class="{{ $field }}"></label>
        <label class="{{ $label }}">Source category *<select name="category" class="{{ $field }}">@foreach(Source::CATEGORIES as $key => $text)<option value="{{ $key }}" @selected(old('category', $source->category) === $key)>{{ $text }}</option>@endforeach</select></label>
        <label class="{{ $label }}">Publish into community category<select name="category_id" class="{{ $field }}"><option value="">Choose later</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((int) old('category_id', $source->category_id) === $category->id)>{{ $category->name_en }}</option>@endforeach</select></label>
        <label class="{{ $label }} md:col-span-2">Official website *<input type="url" name="source_url" required maxlength="500" placeholder="https://www.example.go.kr/" value="{{ old('source_url', $source->source_url) }}" class="{{ $field }}"></label>
        <label class="{{ $label }}">How it is collected *<select name="adapter" class="{{ $field }}">@foreach(Source::ADAPTERS as $key => $text)<option value="{{ $key }}" @selected(old('adapter', $source->adapter) === $key)>{{ $text }}</option>@endforeach</select></label>
        <label class="{{ $label }}">Feed, API or page address<input type="url" name="endpoint_url" maxlength="500" value="{{ old('endpoint_url', $source->endpoint_url) }}" class="{{ $field }}"></label>
        <label class="{{ $label }}">Publishing<select name="publishing_mode" class="{{ $field }}">@foreach(Source::MODES as $key => $text)<option value="{{ $key }}" @selected(old('publishing_mode', $source->publishing_mode) === $key)>{{ $text }}</option>@endforeach</select></label>
        <div class="grid grid-cols-2 gap-3">
            <label class="{{ $label }}">Check every (minutes)<input type="number" name="poll_minutes" min="15" max="10080" required value="{{ old('poll_minutes', $source->poll_minutes) }}" class="{{ $field }}"></label>
            <label class="{{ $label }}">Priority (1 highest)<input type="number" name="priority" min="1" max="5" required value="{{ old('priority', $source->priority) }}" class="{{ $field }}"></label>
        </div>
        <label class="{{ $label }} md:col-span-2">Keywords, separated by commas<textarea name="keywords" rows="2" class="{{ $field }}">{{ old('keywords', implode(', ', $source->keywords ?? [])) }}</textarea></label>
        <label class="{{ $label }} md:col-span-2">Notes<textarea name="notes" rows="3" maxlength="2000" class="{{ $field }}">{{ old('notes', $source->notes) }}</textarea></label>
    </div>

    <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200">
        <input type="checkbox" name="auto_draft" value="1" @checked(old('_token') ? old('auto_draft') : $source->auto_draft) class="mt-1 rounded border-gray-300">
        <span>Write Nepali drafts from new notices automatically<span class="block text-xs text-gray-400">Uses your Gemini key, within the daily limit in AI content. Drafts wait for you to publish.</span></span>
    </label>

    <p class="text-xs text-gray-400">Publishing choices take effect once review and publishing are built. Changing the address or type marks the source as untested.</p>
    <div class="flex gap-2 justify-end">
        <a href="/admin/gov-sources" class="px-4 py-2 rounded-lg border border-gray-200 dark:border-gray-600 text-sm text-gray-600 dark:text-gray-300">Cancel</a>
        <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save</button>
    </div>
</form>

@if($source->exists)
<div class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-sm text-gray-600 dark:text-gray-300">
    <h2 class="font-bold text-gray-900 dark:text-white">Recent runs</h2>
    <ul class="mt-2 space-y-1">
        @forelse($runs as $run)
        <li class="break-words"><span class="font-semibold {{ $run->status === 'failed' ? 'text-red-600' : '' }}">{{ ucfirst($run->status) }}</span> ({{ $run->trigger }}){{ $run->status === 'success' ? ": {$run->found} found, {$run->added} new, {$run->changed} changed, {$run->duplicates} duplicate" : '' }}{{ $run->message ? ': ' . $run->message : '' }} <span class="text-xs text-gray-400">{{ $run->created_at?->diffForHumans() }}</span></li>
        @empty
        <li class="text-gray-400">Not tested or collected yet.</li>
        @endforelse
    </ul>
</div>
@endif
@endsection
