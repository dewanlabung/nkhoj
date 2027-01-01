@extends('layouts.app')
@section('title', 'भिसा बाटो — भिसा सेन्टर')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4';
    $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-sm';
    $icons = ['met' => '✅', 'short' => '⚠️', 'unknown' => '❓'];
@endphp
<div class="space-y-4">
    <a href="/visa" class="text-sm font-semibold text-brand-600">← भिसा सेन्टर</a>
    <form method="GET" action="/visa/path" class="{{ $card }} grid sm:grid-cols-3 gap-3 items-end">
        <label class="text-xs font-semibold text-gray-500">अहिलेको भिसा<select name="from" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected($from === $t->code)>{{ $t->code }} · {{ $t->name_ne }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-gray-500">लक्ष्य भिसा<select name="to" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected($to === $t->code)>{{ $t->code }} · {{ $t->name_ne }}</option>@endforeach</select></label>
        <button class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">बाटो हेर्नुहोस्</button>
    </form>
    @include('visa._routes')
    @if($preview)<p class="text-xs font-semibold text-amber-600">Admin preview: includes unchecked rules that members cannot see.</p>@endif
    @if($from && $to)
        @if($from === $to)<p class="{{ $card }} text-sm text-gray-700 dark:text-gray-200">तपाईं यही भिसामा हुनुहुन्छ।</p>
        @else
            @if($result['forbidden'])<p class="{{ $card }} text-sm font-semibold text-red-600">⛔ {{ $from }} बाट {{ $to }} मा सिधै परिवर्तन गर्न मिल्दैन।</p>@endif
            @forelse($result['routes'] as $n => $route)
            <section class="{{ $card }}">
                <h2 class="font-bold text-gray-900 dark:text-white">{{ $n ? 'अर्को बाटो' : 'छोटो बाटो' }} <span class="text-xs font-normal text-gray-500">कम्तीमा करिब {{ $route['months'] }} महिना (अनुमान)</span></h2>
                @foreach($route['steps'] as $step)
                <div class="mt-3 border-l-4 border-brand-500 pl-3">
                    <p class="font-semibold text-gray-900 dark:text-white">{{ $step['rule']->from_code }} → <a href="/visa/{{ $step['rule']->to_code }}" class="text-brand-600">{{ $step['rule']->to_code }}</a></p>
                    <ul class="text-sm text-gray-700 dark:text-gray-200">
                        @foreach($step['conditions'] as $c)<li>{{ $icons[$c['state']] }} {{ $c['label'] }}@if($c['gap']) <span class="text-amber-600">(अझै {{ number_format($c['gap']) }} चाहियो)</span>@endif</li>@endforeach
                    </ul>
                    <p class="text-xs text-gray-400">@if($step['rule']->checked_on)जाँच: {{ $step['rule']->checked_on->format('Y-m-d') }}@else⚠ जाँच भएको छैन@endif @if($step['rule']->source_url) · <a href="{{ $step['rule']->source_url }}" target="_blank" rel="noopener nofollow" class="underline">स्रोत</a>@endif</p>
                </div>
                @endforeach
            </section>
            @empty
            <p class="{{ $card }} text-sm text-gray-700 dark:text-gray-200">जाँच गरिएका नियमहरूमा {{ $from }} बाट {{ $to }} को बाटो भेटिएन। यसको अर्थ “निषेध” होइन। 1345 मा सोध्नुहोस्।</p>
            @endforelse
        @endif
    @endif
    <p class="text-xs text-gray-400">✅ पुगेको · ⚠️ पुगेको छैन · ❓ थाहा छैन वा आफैं जाँच्नुपर्ने। आफ्नो विवरण <a href="/visa" class="underline">भिसा सेन्टरमा</a> राख्नुहोस्। यो अनुमान हो, निर्णय अध्यागमन कार्यालयले गर्छ।</p>
</div>
@endsection
