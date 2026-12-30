@extends('layouts.admin')
@section('title', 'Visa updates (AI)')

@section('content')
@php $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800'; @endphp
<div class="space-y-4">
    <a href="/admin/visa" class="text-sm text-gray-500">← Visa center</a>
    @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
    <form method="POST" action="/admin/visa/updates" enctype="multipart/form-data" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 space-y-3" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Reading… this can take a minute or two'">
        @csrf
        <p class="text-sm text-gray-500">Give the AI an official document. It suggests changes for one visa; nothing changes until you approve. For a large manual, upload only the pages for that visa.</p>
        <div class="grid sm:grid-cols-3 gap-3">
            <label class="text-xs font-semibold text-gray-500">Visa<select name="visa_code" required class="{{ $field }}">@foreach($codes as $code)<option value="{{ $code }}" @selected(old('visa_code') === $code)>{{ $code }}</option>@endforeach</select></label>
            <label class="text-xs font-semibold text-gray-500">Document name and date<input name="source_label" required value="{{ old('source_label') }}" class="{{ $field }}"></label>
            <label class="text-xs font-semibold text-gray-500">Official link (optional)<input type="url" name="source_url" value="{{ old('source_url') }}" class="{{ $field }}"></label>
        </div>
        <label class="block text-xs font-semibold text-gray-500">PDF, up to 14 MB<input type="file" name="pdf" accept="application/pdf" class="{{ $field }}"></label>
        <label class="block text-xs font-semibold text-gray-500">or paste the text<textarea name="text" rows="6" class="{{ $field }}">{{ old('text') }}</textarea></label>
        <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Read and suggest changes</button>
    </form>
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Suggestions</h2>
        @forelse($proposals as $p)
        <a href="/admin/visa/updates/{{ $p->id }}" class="flex flex-wrap justify-between gap-2 py-2 border-t border-gray-100 dark:border-gray-700 text-sm text-gray-800 dark:text-gray-200">
            <span><strong>{{ $p->visa_code }}</strong> {{ $p->source_label }}</span><span class="text-xs {{ $p->status === 'pending' ? 'text-amber-600' : 'text-gray-400' }}">{{ $p->status }} · {{ count($p->items) }} items · {{ $p->created_at->diffForHumans() }}</span>
        </a>
        @empty<p class="text-sm text-gray-400">Nothing yet.</p>@endforelse
    </div>
</div>
@endsection
