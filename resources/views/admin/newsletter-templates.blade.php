@extends('layouts.admin')
@section('title', isset($template) ? 'Newsletter › Edit Template' : 'Newsletter › New Template')
@section('content')
@php $field = 'mt-1.5 w-full rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white'; @endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl font-semibold text-gray-900 dark:text-white">{{ isset($template) ? 'Edit Template' : 'New Template' }}</h2>
        <a href="/admin/newsletter?tab=templates" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200">← Go Back</a>
    </div>
    @if($errors->any())<p class="rounded-lg bg-rose-50 text-rose-800 p-3 text-sm">{{ $errors->first() }}</p>@endif

    <form method="POST" action="{{ isset($template) ? '/admin/newsletter/templates/'.$template->id : '/admin/newsletter/templates' }}"
          class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 sm:p-6 space-y-5">
        @csrf
        @isset($template) @method('PUT') @endisset
        <label class="block text-sm font-medium text-gray-900 dark:text-white">Template name
            <input name="name" required maxlength="150" value="{{ old('name', $template->name ?? '') }}" class="{{ $field }}"></label>
        <label class="block text-sm font-medium text-gray-900 dark:text-white">Email subject
            <input id="tpl-subject" name="subject" required maxlength="255" value="{{ old('subject', $template->subject ?? '') }}" class="{{ $field }}"></label>
        <div>
            <label class="block text-sm font-medium text-gray-900 dark:text-white mb-1.5" for="tpl-body">Design</label>
            <textarea id="tpl-body" name="html_content" rows="14" class="{{ $field }}">{{ old('html_content', $template->html_content ?? '') }}</textarea>
            <p class="mt-1.5 text-sm text-gray-500">{site_name}, {site_url} and {date} are filled in when sent. Replace text in [square brackets] before sending.</p>
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
            <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $template->is_default ?? false))> Show this template first</label>
        <div class="flex justify-end">
            <button class="rounded-lg bg-gray-900 dark:bg-white px-5 py-2.5 text-sm font-semibold text-white dark:text-gray-900">Save Template</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@include('partials.tinymce', ['editorId' => 'tpl-body', 'height' => 620, 'mediaType' => 'posts', 'convertUrls' => false])
@endpush
