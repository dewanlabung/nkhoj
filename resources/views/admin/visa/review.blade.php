@extends('layouts.admin')
@section('title', 'Review ' . $proposal->visa_code . ' changes')

@section('content')
@php $pending = $proposal->status === 'pending'; @endphp
<div class="space-y-3">
    <a href="/admin/visa/updates" class="text-sm text-gray-500">← Suggestions</a>
    <p class="text-sm text-gray-700 dark:text-gray-200">{{ $proposal->source_label }} @if($proposal->source_url)· <a href="{{ $proposal->source_url }}" target="_blank" rel="noopener nofollow" class="underline">source</a>@endif · {{ $proposal->status }}</p>
    <form method="POST" action="/admin/visa/updates/{{ $proposal->id }}" class="space-y-3">
        @csrf
        @foreach($proposal->items as $i => $item)
        <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 space-y-2">
            <label class="flex items-center gap-2 text-sm font-bold text-gray-900 dark:text-white"><input type="checkbox" name="accept[]" value="{{ $i }}" @disabled(!$pending)>
                {{ $item['kind'] === 'field' ? ucfirst($item['field']) : ($item['kind'] === 'rule' ? "Rule {$item['from']} → {$item['to']}: {$item['status']}, {$item['min_months']} months" : "New test: {$item['title']} (pass {$item['pass_score']})") }}</label>
            <p class="text-xs text-gray-500">Source says: “{{ $item['quote'] }}”</p>
            @if($item['found'] === false)<p class="text-xs font-semibold text-red-600">⚠ These words were not found in the text you pasted. Check before accepting.</p>@endif
            <div class="grid lg:grid-cols-2 gap-3">
                <div class="min-w-0"><p class="text-xs font-semibold text-gray-500">Now</p><pre class="whitespace-pre-wrap break-words text-xs text-gray-500">{{ $item['old'] ?: '(empty)' }}</pre></div>
                <label class="block min-w-0 text-xs font-semibold text-gray-500">Suggested (you can edit)<textarea name="value[{{ $i }}]" rows="6" @disabled(!$pending) class="mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800">{{ $item['value'] }}</textarea></label>
            </div>
        </section>
        @endforeach
        @if($pending)
        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="verified" value="1" class="mt-1"> I compared the ticked changes with the official source (marks them as checked, so members see them)</label>
        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="notify" value="1" class="mt-1"> Tell members who are on {{ $proposal->visa_code }}</label>
        <div class="flex gap-2">
            <button name="action" value="apply" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Apply ticked changes</button>
            <button name="action" value="reject" class="px-5 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Reject all</button>
        </div>
        @endif
    </form>
</div>
@endsection
