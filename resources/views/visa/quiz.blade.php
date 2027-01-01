@extends('layouts.app')
@section('title', $quiz->title)

@section('content')
@php $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4'; @endphp
{{-- Answers never leave the browser; the score is added up here. --}}
<div class="space-y-4" x-data="{
        questions: @js($quiz->questions), pass: {{ (int) $quiz->pass_score }}, picked: {},
        get score() { return Object.entries(this.picked).reduce((n, [q, o]) => n + this.questions[q].options[o].points, 0) },
        get answered() { return Object.keys(this.picked).length },
    }">
    <a href="/visa" class="text-sm font-semibold text-brand-600">← भिसा सेन्टर</a>
    <div class="{{ $card }}">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">{{ $quiz->title }}</h1>
        @if($quiz->intro)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1">{{ $quiz->intro }}</p>@endif
        @unless($quiz->is_active)<p class="text-xs font-semibold text-amber-600 mt-2">Preview: members cannot see this test yet.</p>@endunless
    </div>
    @unless($quiz->checked_on)<p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">⚠ यो अंक तालिका आधिकारिक स्रोतसँग जाँच भएको छैन।</p>@endunless
    @foreach($quiz->questions as $i => $question)
    <fieldset class="{{ $card }}">
        <legend class="sr-only">{{ $question['text'] }}</legend>
        <p class="font-bold text-gray-900 dark:text-white mb-2" aria-hidden="true">{{ $i + 1 }}. {{ $question['text'] }}</p>
        <div class="grid sm:grid-cols-2 gap-2">
            @foreach($question['options'] as $j => $option)
            <label class="flex items-center justify-between gap-2 rounded-xl border px-3 py-2.5 cursor-pointer text-sm text-gray-700 dark:text-gray-200" :class="picked[{{ $i }}] === {{ $j }} ? 'border-brand-500' : 'border-gray-200 dark:border-gray-700'">
                <span class="flex items-center gap-2"><input type="radio" name="q{{ $i }}" @change="picked[{{ $i }}] = {{ $j }}"> {{ $option['label'] }}</span>
                <span class="text-xs text-gray-400 whitespace-nowrap">{{ $option['points'] }} अंक</span>
            </label>
            @endforeach
        </div>
    </fieldset>
    @endforeach
    <div class="sticky bottom-16 md:bottom-4 {{ $card }} shadow-lg flex flex-wrap items-center justify-between gap-2" role="status" aria-live="polite">
        <span class="text-sm text-gray-700 dark:text-gray-200">
            <span x-show="answered < questions.length" x-text="answered + ' / ' + questions.length + ' प्रश्नको उत्तर दिनुभयो'"></span>
            <span x-show="answered === questions.length && pass && score >= pass" x-cloak class="font-semibold text-green-600">🎉 आवश्यक अंक पुग्यो। अरू शर्त पनि जाँच्नुहोस्।</span>
            <span x-show="answered === questions.length && pass && score < pass" x-cloak class="font-semibold text-red-600" x-text="'अझै ' + (pass - score) + ' अंक चाहियो'"></span>
        </span>
        <span class="text-2xl font-bold text-gray-900 dark:text-white"><span x-text="score">0</span>@if($quiz->pass_score)<span class="text-base text-gray-400"> / {{ $quiz->pass_score }}</span>@endif</span>
    </div>
    <p class="text-xs text-gray-400">@if($quiz->checked_on)अन्तिम जाँच: {{ $quiz->checked_on->format('Y-m-d') }}. @endif @if($quiz->source_url)<a href="{{ $quiz->source_url }}" target="_blank" rel="noopener nofollow" class="underline">आधिकारिक स्रोत</a>. @endif अंक पुगे पनि भिसा पक्का हुँदैन।</p>
</div>
@endsection
