@extends('layouts.admin')
@section('title', 'Visa center')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4';
    $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800';
    $stale = fn ($d) => !$d ? ['Not checked', 'text-amber-600'] : ($d->lt(now()->subDays(90)) ? ['Check again', 'text-amber-600'] : ['Checked ' . $d->format('Y-m-d'), 'text-gray-400']);
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap gap-2">
        <a href="/admin/visa/rules" class="px-4 py-2 rounded-lg border border-indigo-300 text-indigo-600 text-sm font-semibold">Path rules</a>
        <a href="/admin/visa/updates" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">AI updates</a>
    </div>
    @if($errors->any())<p role="alert" class="{{ $card }} text-sm text-red-600">{{ $errors->first() }}</p>@endif
    <p class="text-sm text-gray-500">{{ number_format($members) }} members saved their visa details.@foreach($byVisa as $code => $n) <span class="whitespace-nowrap">· {{ $code }}: {{ $n }}</span>@endforeach</p>
    <section class="{{ $card }}">
        <div class="flex justify-between items-center gap-2 mb-2"><h2 class="font-bold text-sm text-gray-900 dark:text-white">Point tests</h2><a href="/admin/visa/tests/create" class="text-sm font-semibold text-indigo-600">+ New test</a></div>
        @forelse($quizzes as $quiz)
        <div class="flex flex-wrap justify-between gap-2 py-2 border-t border-gray-100 dark:border-gray-700 text-sm">
            <a href="/admin/visa/tests/{{ $quiz->id }}" class="min-w-0 text-gray-800 dark:text-gray-200 font-medium">{{ $quiz->title }}</a>
            <span class="text-xs {{ $stale($quiz->checked_on)[1] }}">{{ $quiz->is_active ? 'Visible' : 'Hidden' }} · {{ $stale($quiz->checked_on)[0] }} · <a href="/visa/test/{{ $quiz->slug }}" class="underline">preview</a></span>
        </div>
        @empty<p class="text-sm text-gray-400">No tests yet.</p>@endforelse
    </section>
    <section class="{{ $card }}">
        <div class="flex justify-between items-center gap-2 mb-2"><h2 class="font-bold text-sm text-gray-900 dark:text-white">Visa types</h2><a href="/admin/visa/types/create" class="text-sm font-semibold text-indigo-600">+ New visa</a></div>
        @foreach($types as $type)
        <div class="flex flex-wrap justify-between gap-2 py-2 border-t border-gray-100 dark:border-gray-700 text-sm">
            <a href="/admin/visa/types/{{ $type->id }}" class="min-w-0 text-gray-800 dark:text-gray-200"><strong>{{ $type->code }}</strong> {{ $type->name_ne }}</a>
            <span class="text-xs {{ $stale($type->checked_on)[1] }}">{{ $type->is_active ? 'Visible' : 'Hidden' }} · {{ $stale($type->checked_on)[0] }}</span>
        </div>
        @endforeach
    </section>
    <form method="POST" action="/admin/visa/targets" class="{{ $card }} space-y-3">
        @csrf
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Goal progress targets</h2>
        <p class="text-xs text-gray-400">0 hides that bar. Members can set their own income and hour targets.</p>
        <div class="grid sm:grid-cols-3 gap-3">
            <label class="text-xs font-semibold text-gray-500">Yearly income (만원)<input type="number" min="0" name="income" value="{{ $targets['income'] }}" class="{{ $field }}"></label>
            <label class="text-xs font-semibold text-gray-500">Volunteer hours<input type="number" min="0" name="volunteer" value="{{ $targets['volunteer'] }}" class="{{ $field }}"></label>
            <label class="text-xs font-semibold text-gray-500">KIIP level<input type="number" min="0" max="5" name="kiip" value="{{ $targets['kiip'] }}" class="{{ $field }}"></label>
        </div>
        <div class="grid sm:grid-cols-3 gap-3">
            @foreach(['gni' => 'GNI per person (만원), 0 = use income target', 'assets' => 'Asset target (만원), 0 = none', 'mismatch_days' => 'Warn when visa and contract end differ by more than (days)'] as $name => $text)
            <label class="text-xs font-semibold text-gray-500">{{ $text }}<input type="number" min="0" name="{{ $name }}" value="{{ $targets[$name] }}" class="{{ $field }}"></label>
            @endforeach
        </div>
        <label class="block text-xs font-semibold text-gray-500">Checklist, one per line<textarea name="checklist" rows="5" class="{{ $field }}">{{ implode("\n", $targets['checklist']) }}</textarea></label>
        <label class="block text-xs font-semibold text-gray-500">Main routes shown to everyone, one per line as <code>name: E-9 &gt; E-7-4 &gt; F-5</code><textarea name="routes" rows="5" class="{{ $field }}">{{ implode("\n", $targets['routes']) }}</textarea></label>
        <label class="block text-xs font-semibold text-gray-500">Official terms, one per line as <code>Nepali = 한국어</code><textarea name="terms" rows="8" class="{{ $field }}">{{ implode("\n", $targets['terms']) }}</textarea></label>
        <label class="block text-xs font-semibold text-gray-500">Daily notice watcher: words to look for, one per line as <code>word = visa codes</code>. It reads notices from your enabled sources in Gov Info, and its suggestions wait in AI updates.<textarea name="watch_words" rows="6" class="{{ $field }}">{{ implode("\n", $targets['watch_words']) }}</textarea></label>
        <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save targets, routes and terms</button>
    </form>
</div>
@endsection
