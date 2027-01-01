@extends('layouts.app')
@section('title', 'Edit poll')
@section('shell', 'off')

@section('content')
@php $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-sm'; @endphp
<div class="px-4 py-6">
    <form method="POST" action="/polls/{{ $poll->id }}" class="space-y-4" x-data="{ extra: {{ count(old('new_options', [])) }} }">
        @csrf @method('PUT')
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">Edit poll</h1>
        @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300">Question<input name="question" required maxlength="255" value="{{ old('question', $poll->question) }}" class="{{ $field }}"></label>
        <fieldset class="space-y-2">
            <legend class="text-xs font-semibold text-gray-600 dark:text-gray-300">Answers <span class="font-normal text-gray-400">(clearing one removes it and its votes)</span></legend>
            @foreach($poll->options as $option)
            <input name="options[{{ $option->id }}]" maxlength="200" aria-label="Answer {{ $loop->iteration }}" value="{{ old('options.' . $option->id, $option->text) }}" class="{{ $field }}">
            @endforeach
            <template x-for="i in extra" :key="i"><input name="new_options[]" maxlength="200" aria-label="New answer" class="{{ $field }}"></template>
            <button type="button" @click="extra++" class="text-sm text-brand-600 font-semibold">+ Add answer</button>
        </fieldset>
        <div class="grid sm:grid-cols-2 gap-4">
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300">Who can see it
                <select name="audience" class="{{ $field }}">@foreach(['public' => 'Public', 'friends' => 'Friends', 'only_me' => 'Only me'] as $value => $label)<option value="{{ $value }}" @selected(old('audience', $poll->audience) === $value)>{{ $label }}</option>@endforeach</select>
            </label>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300">Closes (optional)<input type="datetime-local" name="expires_at" value="{{ old('expires_at', $poll->expires_at?->format('Y-m-d\TH:i')) }}" class="{{ $field }}"></label>
        </div>
        <div class="flex justify-end gap-2">
            <a href="/polls/{{ $poll->id }}" class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-600 dark:text-gray-300">Cancel</a>
            <button class="px-5 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">Save</button>
        </div>
    </form>
</div>
@endsection
