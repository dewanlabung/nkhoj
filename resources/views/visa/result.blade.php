@extends('layouts.app')
@section('title', 'मेरो विश्लेषण')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4';
    $percent = $score['max'] > 0 ? (int) min(100, round($score['total'] / $score['max'] * 100)) : 0;
@endphp
<div class="space-y-4">
    <a href="/visa" class="text-sm font-semibold text-brand-600">← भिसा सेन्टर</a>
    @if(session('success'))<p role="status" class="rounded-xl bg-green-50 dark:bg-green-900/20 text-green-700 px-4 py-3 text-sm">{{ session('success') }}</p>@endif
    <div class="{{ $card }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">मेरो विश्लेषण</h1>
            <a href="/visa/test/{{ $quiz->slug }}" @if($quiz->slug === 'profile') onclick="if (document.getElementById('dlg-survey')) { visaOpen('survey'); return false; }" @endif class="px-3 py-1.5 rounded-lg border border-brand-500 text-brand-600 text-sm font-semibold">✎ उत्तर सच्याउने</a>
        </div>
        <p class="text-sm text-gray-500">{{ $quiz->title }} · {{ $savedAt }} · {{ $score['answered'] }} / {{ count($quiz->questions) }} प्रश्नको उत्तर</p>
        @if($score['max'] > 0)
        <div class="flex items-center gap-4 mt-3">
            <div class="w-28 h-28 shrink-0 rounded-full grid place-items-center" style="background:conic-gradient(#4f46e5 {{ $percent }}%, rgba(148,163,184,.3) 0)">
                <div class="w-20 h-20 rounded-full bg-white dark:bg-gray-800 grid place-content-center text-center"><span class="text-2xl font-bold text-gray-900 dark:text-white">{{ $score['total'] }}</span><span class="text-xs text-gray-500">/ {{ $score['max'] }}</span></div>
            </div>
            @if($score['pass'])<p class="text-sm text-gray-700 dark:text-gray-200">पास रेखा <strong>{{ $score['pass'] }}</strong><br>
                @if($score['passed'])<strong class="text-green-600">आवश्यक अंक पुग्यो</strong>@elseif($score['total'] >= $score['pass'])<strong class="text-red-600">अंक पुग्यो, तर तलका शर्त पुगेनन्</strong>@else बाँकी <strong class="text-red-600">{{ $score['pass'] - $score['total'] }} अंक</strong>@endif</p>@endif
        </div>
        @endif
        @if($score['blocked'])
        <div role="alert" class="mt-3 rounded-xl border-2 border-red-500 bg-red-50 dark:bg-red-900/20 p-3 text-sm text-red-800 dark:text-red-200">
            <strong>⚠ पूरा नभएका अनिवार्य शर्त</strong>
            <ul class="list-disc pl-5">@foreach($score['blocked'] as $text)<li>{{ $text }}</li>@endforeach</ul>
        </div>
        @endif
        @if($score['max'] > 0 && !$quiz->checked_on)<p class="mt-2 text-xs text-amber-600">⚠ यो अंक तालिका आधिकारिक स्रोतसँग जाँच भएको छैन।</p>@endif
    </div>

    @if($score['max'] > 0)
    <div class="{{ $card }}">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">अंक कहाँबाट आयो</h2>
        @include('visa._bars', ['bars' => collect($score['steps'])->where('max', '>', 0)->map(fn ($s) => ['label' => $s['label'], 'have' => $s['got'], 'need' => $s['max'], 'percent' => (int) max(0, min(100, round($s['got'] / $s['max'] * 100))), 'source' => 'site'])->all()])
    </div>
    @if($score['next'])
    <div class="{{ $card }}">
        <h2 class="font-bold text-gray-900 dark:text-white">अब गर्न सकिने काम</h2>
        <ul class="mt-1 divide-y divide-gray-100 dark:divide-gray-700">
            @foreach($score['next'] as $n)
            <li class="flex justify-between gap-3 py-2 text-sm text-gray-700 dark:text-gray-200"><span class="min-w-0">{{ $n['question'] }}: <strong>{{ $n['aim'] }}</strong></span><span class="font-bold text-green-600 whitespace-nowrap">+{{ $n['gain'] }}</span></li>
            @endforeach
        </ul>
    </div>
    @endif
    @if($canExplain)
    <div class="{{ $card }}" x-data="{ text: '', busy: false,
            async ask() { this.busy = true;
                const r = await fetch('/visa/test/{{ $quiz->slug }}/explain', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } }).catch(() => null);
                const j = r ? await r.json().catch(() => ({})) : {};
                this.text = j.text || j.message || 'अहिले उपलब्ध छैन।'; this.busy = false; } }">
        <h2 class="font-bold text-gray-900 dark:text-white">AI को व्याख्या</h2>
        <p class="text-xs text-gray-500">प्रश्नका नाम र अंक मात्र Google Gemini लाई पठाइन्छ; तपाईंको नाम, मिति वा आम्दानी पठाइँदैन।</p>
        <p class="mt-2 text-sm text-gray-700 dark:text-gray-200 whitespace-pre-line" x-show="text" x-cloak x-text="text" role="status"></p>
        <button type="button" x-show="!text" @click="ask()" :disabled="busy" class="mt-2 px-4 min-h-[44px] rounded-lg border border-brand-500 text-brand-600 text-sm font-semibold" x-text="busy ? 'पर्खनुहोस्…' : 'AI लाई सोध्ने'">AI लाई सोध्ने</button>
    </div>
    @endif
    @endif

    @include('visa._countdown')
    @include('visa._journey')
    @include('visa._targets')
    @include('visa._suggestions')
    @include('visa._readiness')
    @include('visa._portfolio')
    @include('visa._dialogs')
    @include('visa._survey_dialog')

    <div class="flex flex-wrap gap-2">
        <a href="/visa" class="flex-1 min-h-[44px] grid place-items-center rounded-lg bg-brand-500 text-white text-sm font-semibold px-4">मेरो लक्ष्य र प्रगति</a>
        <a href="/visa/test/{{ $quiz->slug }}" class="flex-1 min-h-[44px] grid place-items-center rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200 px-4">उत्तर सच्याउने</a>
    </div>
    <p class="text-xs text-gray-400">यो तयारी सूची हो, योग्यताको निर्णय होइन। @if($quiz->source_url)<a href="{{ $quiz->source_url }}" target="_blank" rel="noopener nofollow" class="underline">आधिकारिक स्रोत</a>@endif</p>
</div>
@endsection
