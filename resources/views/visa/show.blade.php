@extends('layouts.app')
@section('title', $type->code . ' ' . $type->name_ne . ' — भिसा सेन्टर')

@section('content')
@php $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4'; @endphp
<div class="space-y-4">
    <a href="/visa" class="text-sm font-semibold text-brand-600">← भिसा सेन्टर</a>
    <div class="{{ $card }}">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $type->code }} · {{ $type->name_ne }}</h1>
        <p class="text-sm text-gray-500">{{ $type->name_ko }}</p>
        @if($type->summary)<p class="mt-2 text-gray-700 dark:text-gray-200 whitespace-pre-line">{{ $type->summary }}</p>@endif
    </div>
    @if($type->checked_on)
    <p class="text-xs text-gray-500">अन्तिम जाँच: {{ $type->checked_on->format('Y-m-d') }}@if($type->source_url) · <a href="{{ $type->source_url }}" target="_blank" rel="noopener nofollow" class="underline">आधिकारिक स्रोत</a>@endif</p>
    @else
    <p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">⚠ यो पृष्ठ आधिकारिक स्रोतसँग अझै जाँच भएको छैन। कुनै निर्णय गर्नुअघि HiKorea वा 1345 मा पक्का गर्नुहोस्।</p>
    @endif
    @foreach(['requirements' => 'शर्तहरू', 'documents' => 'चाहिने कागजात', 'changes' => 'भिसा परिवर्तन'] as $field => $heading)
    <section class="{{ $card }}">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">{{ $heading }}</h2>
        @if($lines = $type->lines($field))
            <ul class="space-y-1.5 text-sm text-gray-700 dark:text-gray-200">
                @foreach($lines as $line)
                <li>@if($field === 'documents')<label class="flex items-start gap-2"><input type="checkbox" class="mt-1"> <span>{{ $line }}</span></label>@else• {{ $line }}@endif</li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-gray-500">जानकारी थपिँदैछ।</p>
        @endif
    </section>
    @endforeach
    @foreach($quizzes as $quiz)<a href="/visa/test/{{ $quiz->slug }}" class="{{ $card }} block font-bold text-brand-600">{{ $quiz->title }} →</a>@endforeach
    <a href="/questions" class="{{ $card }} block text-sm font-semibold text-gray-700 dark:text-gray-200">प्रश्न छ? समुदायलाई सोध्नुहोस् →</a>
</div>
@endsection
