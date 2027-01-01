@extends('layouts.app')
@section('title', $quiz->title)

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4';
    $hasPoints = collect($quiz->questions)->flatMap(fn ($q) => $q['options'] ?? [])->max('points') > 0;
@endphp
<div class="space-y-4">
    <a href="/visa" class="text-sm font-semibold text-brand-600">← भिसा सेन्टर</a>
    <div class="{{ $card }}">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">{{ $quiz->title }}</h1>
        @if($quiz->intro)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1">{{ $quiz->intro }}</p>@endif
        @unless($quiz->is_active)<p class="text-xs font-semibold text-amber-600 mt-2">Preview: members cannot see this test yet.</p>@endunless
    </div>
    @if($hasPoints && !$quiz->checked_on)<p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">⚠ यो अंक तालिका आधिकारिक स्रोतसँग जाँच भएको छैन।</p>@endif
    @if($errors->any())<p role="alert" class="rounded-xl bg-red-50 dark:bg-red-900/20 text-red-700 px-4 py-3 text-sm">{{ $errors->first() }}</p>@endif

    @include('visa._survey')

    <p class="text-xs text-gray-400">@if($quiz->checked_on)अन्तिम जाँच: {{ $quiz->checked_on->format('Y-m-d') }}. @endif @if($quiz->source_url)<a href="{{ $quiz->source_url }}" target="_blank" rel="noopener nofollow" class="underline">आधिकारिक स्रोत</a>. @endif अंक पुगे पनि भिसा पक्का हुँदैन। राहदानी वा ARC नम्बर नलेख्नुहोस्।</p>
</div>
@endsection
