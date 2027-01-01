@extends('layouts.admin')
@section('title', $quiz->exists ? 'Edit test' : 'New test')

@section('content')
@php $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800'; @endphp
<div class="space-y-3">
<form method="POST" action="/admin/visa/tests{{ $quiz->exists ? '/' . $quiz->id : '' }}" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 space-y-3">
    @csrf
    @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
    <div class="grid sm:grid-cols-4 gap-3">
        <label class="text-xs font-semibold text-gray-500 sm:col-span-2">Title<input name="title" required value="{{ old('title', $quiz->title) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Visa<select name="visa_code" class="{{ $field }}"><option value="">—</option>@foreach($codes as $code)<option value="{{ $code }}" @selected(old('visa_code', $quiz->visa_code) === $code)>{{ $code }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-gray-500">Points needed to pass<input type="number" min="0" name="pass_score" required value="{{ old('pass_score', $quiz->pass_score) }}" class="{{ $field }}"></label>
    </div>
    <label class="block text-xs font-semibold text-gray-500">Short introduction<input name="intro" value="{{ old('intro', $quiz->intro) }}" class="{{ $field }}"></label>
    <label class="block text-xs font-semibold text-gray-500">Questions and points
        <textarea name="questions_text" rows="18" required class="{{ $field }} font-mono" placeholder="उमेर&#10;- १९–२६ | 30&#10;- २७–३३ | 60&#10;&#10;कोरियन भाषा&#10;- तह २ | 50&#10;- तह ३ | 80">{{ old('questions_text', $quiz->asText()) }}</textarea></label>
    <div class="text-xs text-gray-400 space-y-1">
        <p>A question on its own line, then one "- choice | points" line for each answer. Leave a blank line between questions.</p>
        <p>For a step-by-step survey: <code># Step name</code> starts a step. Add <code>{key:type}</code> after a question; types are choice, multi, number, text, date, visa. Number answers use ranges: <code>- 18-24 | 5</code>. A stored value goes after <code>=</code>: <code>- Level 2 = 2 | 10</code>. Use <code>| !</code> for an answer that rules someone out, and a line <code>* min 50</code> for a question that needs at least that many points, or <code>* cap 40</code> to limit what its whole step can count.</p>
        <p>These keys also fill the member's profile: visa_code, goal_code, entry_date, age, kiip, topik, degree, income, volunteer, faculty, certs.</p>
    </div>
    <div class="grid sm:grid-cols-3 gap-3">
        <label class="text-xs font-semibold text-gray-500">Official source link<input type="url" name="source_url" value="{{ old('source_url', $quiz->source_url) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Checked against the source on<input type="date" name="checked_on" value="{{ old('checked_on', $quiz->checked_on?->format('Y-m-d')) }}" class="{{ $field }}"></label>
        <label class="text-xs font-semibold text-gray-500">Address (optional)<input name="slug" value="{{ old('slug', $quiz->slug) }}" class="{{ $field }}"></label>
    </div>
    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $quiz->is_active))> Visible to members</label>
    <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save</button>
    <a href="/admin/visa" class="text-sm text-gray-500 ml-2">Back</a>
</form>
@if($quiz->exists)
<form method="POST" action="/admin/visa/tests/{{ $quiz->id }}" onsubmit="return confirm('Delete this test?')">@csrf @method('DELETE')<button class="text-sm font-semibold text-red-600">Delete test</button></form>
@endif
</div>
@endsection
