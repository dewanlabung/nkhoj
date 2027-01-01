@extends('layouts.app')
@section('title', 'भिसा सेन्टर')
@section('shell', 'off')

@section('content')
@php $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4'; @endphp
<div class="space-y-4 py-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div><h1 class="text-2xl font-bold text-gray-900 dark:text-white">भिसा सेन्टर</h1>
            <p class="text-sm text-gray-500 @auth hidden sm:block @endauth">आफ्नो भिसा र करारको दिन गन्नुहोस्, लक्ष्यको तयारी हेर्नुहोस्।</p></div>
        {{-- On a phone the tabs come first; members reach these from inside them. --}}
        <div class="@auth hidden sm:flex @else flex @endauth flex-wrap gap-2">
            <a href="/visa/test/profile" onclick="if (document.getElementById('dlg-survey')) { visaOpen('survey'); return false; }" class="px-4 py-2 rounded-lg border border-brand-500 text-brand-600 text-sm font-semibold">{{ $surveyed ? '✎ सर्वे सच्याउने' : 'सर्वे भर्नुहोस्' }}</a>
            <a href="/visa/path" class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">भिसा बाटो खोज्नुहोस्</a>
            <a href="#types" class="px-2 py-2 text-sm font-semibold text-brand-600">सबै भिसा हेर्नुहोस् →</a>
        </div>
    </div>
    @if(session('success'))<p role="status" class="rounded-xl bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 px-4 py-3 text-sm">{{ session('success') }}</p>@endif

    @guest
    <div class="{{ $card }} text-center">
        <p class="text-gray-700 dark:text-gray-200 mb-3">आफ्नो भिसा मिति राखेर बाँकी दिन हेर्न लगइन गर्नुहोस्।</p>
        <a href="/login" class="inline-block px-5 py-2.5 rounded-lg bg-brand-500 text-white text-sm font-semibold">लगइन गर्नुहोस्</a>
    </div>
    <p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">यो जानकारी सहयोगका लागि मात्र हो। निर्णय अध्यागमन कार्यालयले गर्छ। पक्का गर्न <a href="https://www.hikorea.go.kr" target="_blank" rel="noopener" class="underline font-semibold">HiKorea</a> हेर्नुहोस् वा <strong>1345</strong> मा फोन गर्नुहोस्।</p>
    @include('visa._routes')
    @include('visa._guide')
    @else
    <div x-data="visaTabs()" @hashchange.window="fromHash()" class="space-y-4 lg:space-y-0 lg:grid lg:grid-cols-[200px_minmax(0,1fr)] lg:gap-4 lg:items-start">
        <div role="tablist" aria-label="भिसा सेन्टर" class="sticky top-0 lg:top-4 z-30 flex lg:flex-col justify-between sm:justify-start sm:gap-4 lg:gap-1 overflow-x-auto bg-white dark:bg-gray-900 border-b lg:border lg:rounded-2xl lg:p-2 border-gray-200 dark:border-gray-700">
            @foreach(['summary' => 'सारांश', 'journey' => 'यात्रा', 'readiness' => 'तयारी', 'profile' => 'प्रोफाइल', 'guide' => 'गाइड'] as $key => $name)
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" :aria-selected="tab === '{{ $key }}'" @click="go('{{ $key }}')"
                :class="tab === '{{ $key }}' ? 'border-brand-500 text-brand-600 font-bold lg:bg-brand-500/10' : 'border-transparent text-gray-500'" class="shrink-0 px-3 min-h-[44px] border-b-[3px] lg:border-b-0 lg:rounded-lg lg:text-left text-sm">{{ $name }}</button>
            @endforeach
        </div>
        <div class="min-w-0 space-y-4">
        <div role="tabpanel" id="panel-summary" aria-labelledby="tab-summary" x-show="tab === 'summary'" class="grid lg:grid-cols-3 gap-4 items-start">
            @include('visa._countdown', ['hero' => true])
            @include('visa._todo')
            @include('visa._glance')
        </div>
        <div role="tabpanel" id="panel-journey" aria-labelledby="tab-journey" x-show="tab === 'journey'" x-cloak class="grid lg:grid-cols-2 gap-4 items-start">
            <div class="space-y-4 min-w-0">@include('visa._journey') @include('visa._targets')</div>
            <div class="space-y-4 min-w-0">
                <a href="/visa/path" class="block text-center px-4 py-2.5 rounded-lg bg-brand-500 text-white text-sm font-semibold sm:hidden">भिसा बाटो खोज्नुहोस्</a>
                @if($suggested)<details class="{{ $card }}" x-init="$el.open = window.innerWidth >= 1024"><summary class="cursor-pointer font-bold text-gray-900 dark:text-white">सम्भावित बाटो</summary><div class="mt-3">@include('visa._suggestions', ['stacked' => true])</div></details>@endif
                <details class="{{ $card }}" x-init="$el.open = window.innerWidth >= 1024"><summary class="cursor-pointer font-bold text-gray-900 dark:text-white">मुख्य बाटोहरू हेर्ने</summary><div class="mt-3">@include('visa._routes')</div></details>
            </div>
        </div>
        <div role="tabpanel" id="panel-readiness" aria-labelledby="tab-readiness" x-show="tab === 'readiness'" x-cloak class="grid lg:grid-cols-2 gap-4 items-start">
            <div class="min-w-0 {{ $portfolio && $portfolio['points'] ? '' : 'lg:col-span-2' }}">@include('visa._readiness')</div>
            <div class="min-w-0">@include('visa._points')</div>
        </div>
        <div role="tabpanel" id="panel-profile" aria-labelledby="tab-profile" x-show="tab === 'profile'" x-cloak class="max-w-full">
            @if($portfolio)
                @include('visa._portfolio', ['folded' => true])
            @else
            <div class="{{ $card }} text-center"><p class="text-sm text-gray-700 dark:text-gray-200 mb-3">सर्वे भरेपछि तपाईंको पोर्टफोलियो यहाँ देखिन्छ।</p>
                <a href="/visa/test/profile" onclick="if (document.getElementById('dlg-survey')) { visaOpen('survey'); return false; }" class="inline-block px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">सर्वे भर्ने</a></div>
            @endif
        </div>
        <div role="tabpanel" id="panel-guide" aria-labelledby="tab-guide" x-show="tab === 'guide'" x-cloak class="space-y-4">
            @include('visa._notices')
            @include('visa._guide')
        </div>
        </div>
    </div>
    <p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">यो जानकारी सहयोगका लागि मात्र हो। निर्णय अध्यागमन कार्यालयले गर्छ। पक्का गर्न <a href="https://www.hikorea.go.kr" target="_blank" rel="noopener" class="underline font-semibold">HiKorea</a> हेर्नुहोस् वा <strong>1345</strong> मा फोन गर्नुहोस्।</p>
    @include('visa._dialogs')
    @include('visa._survey_dialog')
    <script>
        function visaTabs() {
            const names = ['summary', 'journey', 'readiness', 'profile', 'guide'];
            // "#types" is the old link to the visa list, which now lives in the guide tab.
            const named = h => h === 'types' ? 'guide' : (names.includes(h) ? h : null);
            const saved = () => { try { return named(sessionStorage.getItem('visaTab')); } catch (e) { return null; } };
            return {
                // The same tab is shown again after a dialog saves and reloads the page.
                tab: named(location.hash.slice(1)) ?? saved() ?? 'summary',
                init() { if (location.hash === '#types') this.scrollTypes(); },
                scrollTypes() { this.$nextTick(() => document.getElementById('types')?.scrollIntoView()); },
                fromHash() { const t = named(location.hash.slice(1)); if (t) { this.tab = t; if (location.hash === '#types') this.scrollTypes(); } },
                go(t) { this.tab = t; try { sessionStorage.setItem('visaTab', t); } catch (e) {} history.replaceState(null, '', '#' + t); window.scrollTo({ top: 0 }); },
            };
        }
    </script>
    @endguest
</div>
@endsection
