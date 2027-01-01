@extends('layouts.app')
@section('title', 'भिसा सेन्टर')
@section('shell', 'off')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4';
    $field = 'mt-1 w-full min-w-0 rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-sm';
    $label = 'block text-xs font-semibold text-gray-500 min-w-0';
    $d = $profile?->details ?? [];
    $stages = $d['stages'] ?? [];
    $rows = max(4, count($stages) + 1);
    $hints = collect($readiness)->pluck('hint')->filter();
@endphp
<div class="space-y-4 py-4" x-data="{ edit: @js($errors->any()) }">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div><h1 class="text-2xl font-bold text-gray-900 dark:text-white">भिसा सेन्टर</h1>
            <p class="text-sm text-gray-500">आफ्नो भिसा र करारको दिन गन्नुहोस्, लक्ष्यको तयारी हेर्नुहोस्।</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="/visa/path" class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">भिसा बाटो खोज्नुहोस्</a>
            <a href="#types" class="px-2 py-2 text-sm font-semibold text-brand-600">सबै भिसा हेर्नुहोस् →</a>
        </div>
    </div>
    @if(session('success'))<p role="status" class="rounded-xl bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 px-4 py-3 text-sm">{{ session('success') }}</p>@endif
    <p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">यो जानकारी सहयोगका लागि मात्र हो। निर्णय अध्यागमन कार्यालयले गर्छ। पक्का गर्न <a href="https://www.hikorea.go.kr" target="_blank" rel="noopener" class="underline font-semibold">HiKorea</a> हेर्नुहोस् वा <strong>1345</strong> मा फोन गर्नुहोस्।</p>

    @guest
    <div class="{{ $card }} text-center">
        <p class="text-gray-700 dark:text-gray-200 mb-3">आफ्नो भिसा मिति राखेर बाँकी दिन हेर्न लगइन गर्नुहोस्।</p>
        <a href="/login" class="inline-block px-5 py-2.5 rounded-lg bg-brand-500 text-white text-sm font-semibold">लगइन गर्नुहोस्</a>
    </div>
    @else
    <div class="grid lg:grid-cols-2 gap-4">
        <section class="{{ $card }}">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold text-gray-900 dark:text-white">मेरो भिसा @if($profile?->visa_code)<span class="text-brand-600">{{ $profile->visa_code }}</span>@endif</h2>
                <button type="button" @click="edit = !edit" :aria-expanded="edit" aria-controls="visa-form" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ सेट</button>
            </div>
            <div class="grid grid-cols-2 gap-2 text-center mt-3">
                @foreach([['भिसा अवधि', $visa, '#4f46e5'], ['श्रम करार', $contract, '#dc2626']] as [$name, $c, $colour])
                <div class="min-w-0">
                    <div class="mx-auto w-32 h-32 rounded-full grid place-items-center" style="background:conic-gradient({{ $colour }} {{ $c['percent'] ?? 0 }}%, rgba(148,163,184,.3) 0)">
                        <div class="w-24 h-24 rounded-full bg-white dark:bg-gray-800 grid place-content-center">
                            <span class="text-2xl font-bold text-gray-900 dark:text-white">{{ $c ? $c['left'] : '—' }}</span>
                            <span class="text-xs text-gray-500">दिन बाँकी</span>
                        </div>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $name }}</p>
                    <p class="text-xs text-gray-500">{{ $c ? $c['end'] . ' सम्म' : 'मिति राख्नुहोस्' }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section class="{{ $card }}">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold text-gray-900 dark:text-white">भिसा यात्रा @if($timeline['goal'])→ लक्ष्य {{ $timeline['goal']['code'] }}@endif</h2>
                <button type="button" @click="edit = !edit" :aria-expanded="edit" aria-controls="visa-form" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ सेट</button>
            </div>
            @forelse($timeline['stages'] as $s)
                @if($s['gap'])<p class="mt-2 text-xs font-semibold text-red-600">⚠ {{ $s['gap'][0] }} देखि {{ $s['gap'][1] }} सम्म कुनै भिसा राखिएको छैन। म्याद थप चाहिन्छ कि जाँच्नुहोस्।</p>@endif
                <div class="mt-3">
                    <div class="flex flex-wrap justify-between gap-1 text-sm"><strong class="text-gray-900 dark:text-white">{{ $s['code'] }}</strong>
                        <span class="text-xs text-gray-500">{{ $s['start'] }} → {{ $s['end'] }} · {{ $s['done'] >= 1 ? 'पूरा' : ($s['done'] > 0 ? 'अहिले' : 'योजना') }}</span></div>
                    <div class="relative h-3 mt-1">
                        <div class="absolute h-3 rounded border-2 border-brand-500 overflow-hidden" style="left:{{ $s['left'] }}%;width:{{ min($s['width'], 100 - $s['left']) }}%"><div class="h-full bg-brand-500" style="width:{{ $s['done'] * 100 }}%"></div></div>
                    </div>
                </div>
            @empty
                <p class="mt-3 text-sm text-gray-500">⚙ थिचेर कोरिया आएदेखिको भिसा र लक्ष्य राख्नुहोस्।</p>
            @endforelse
            @if($goal = $timeline['goal'])
                @if($goal['gap'])<p class="mt-2 text-xs font-semibold text-red-600">⚠ {{ $goal['gap'][0] }} देखि {{ $goal['gap'][1] }} सम्म कुनै भिसा राखिएको छैन।</p>@endif
                <p class="mt-3 text-sm text-gray-800 dark:text-gray-200">🎯 <strong>{{ $goal['code'] }}: {{ $goal['date'] }}</strong> <span class="text-xs text-gray-500">करिब {{ $goal['months'] }} महिना बाँकी (तपाईंको योजना)</span></p>
            @endif
        </section>
    </div>

    <form id="visa-form" method="POST" action="/visa/me" x-show="edit" x-cloak class="{{ $card }} space-y-4">
        @csrf
        @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            <label class="{{ $label }} col-span-2 md:col-span-1">अहिलेको भिसा<select name="visa_code" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected(old('visa_code', $profile?->visa_code) === $t->code)>{{ $t->code }} · {{ $t->name_ne }}</option>@endforeach</select></label>
            @foreach(['visa_start' => 'भिसा सुरु', 'visa_end' => 'भिसा अन्त्य', 'contract_start' => 'करार सुरु', 'contract_end' => 'करार अन्त्य'] as $name => $text)
            <label class="{{ $label }}">{{ $text }}<input type="date" name="{{ $name }}" value="{{ old($name, $profile?->{$name}?->format('Y-m-d')) }}" class="{{ $field }}"></label>
            @endforeach
        </div>
        <fieldset class="space-y-2">
            <legend class="text-sm font-bold text-gray-900 dark:text-white">कोरिया आएदेखिको भिसा यात्रा</legend>
            @for($i = 0; $i < min($rows, \App\Domains\Visa\Http\Controllers\VisaController::MAX_STAGES); $i++)
            @php $stage = $stages[$i] ?? []; @endphp
            <div class="grid grid-cols-3 gap-2">
                <label class="{{ $label }}">भिसा<select name="stages[{{ $i }}][code]" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected(($stage['code'] ?? '') === $t->code)>{{ $t->code }}</option>@endforeach</select></label>
                <label class="{{ $label }}">सुरु<input type="month" name="stages[{{ $i }}][start]" value="{{ $stage['start'] ?? '' }}" placeholder="2022-07" class="{{ $field }}"></label>
                <label class="{{ $label }}">अन्त्य<input type="month" name="stages[{{ $i }}][end]" value="{{ $stage['end'] ?? '' }}" placeholder="2025-07" class="{{ $field }}"></label>
            </div>
            @endfor
            <div class="grid grid-cols-2 gap-2">
                <label class="{{ $label }}">लक्ष्य भिसा<select name="goal_code" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected(($d['goal_code'] ?? '') === $t->code)>{{ $t->code }} · {{ $t->name_ne }}</option>@endforeach</select></label>
                <label class="{{ $label }}">लक्ष्य महिना<input type="month" name="goal_date" value="{{ $d['goal_date'] ?? '' }}" placeholder="2031-08" class="{{ $field }}"></label>
            </div>
        </fieldset>
        <fieldset>
            <legend class="text-sm font-bold text-gray-900 dark:text-white mb-2">लक्ष्यको तयारी</legend>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                @foreach(['income' => 'वार्षिक आम्दानी (만원)', 'income_target' => 'आम्दानी लक्ष्य (만원)', 'kiip' => 'KIIP पूरा तह (0–5)', 'topik' => 'TOPIK तह (0–6)', 'volunteer' => 'स्वयंसेवा घण्टा', 'volunteer_target' => 'घण्टा लक्ष्य', 'age' => 'उमेर'] as $name => $text)
                <label class="{{ $label }}">{{ $text }}<input type="number" inputmode="numeric" min="0" name="{{ $name }}" value="{{ old($name, $d[$name] ?? '') }}" class="{{ $field }}"></label>
                @endforeach
            </div>
            <div class="grid sm:grid-cols-2 gap-3 mt-3 items-end">
                <label class="{{ $label }}">उच्चतम शिक्षा<select name="degree" class="{{ $field }}"><option value="">—</option>@foreach(['डिग्री छैन', 'डिप्लोमा (전문학사)', 'स्नातक', 'स्नातकोत्तर', 'विद्यावारिधि'] as $k => $v)<option value="{{ $k }}" @selected((string) old('degree', $d['degree'] ?? '') === (string) $k)>{{ $v }}</option>@endforeach</select></label>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 pb-2"><input type="hidden" name="married" value="0"><input type="checkbox" name="married" value="1" @checked(old('married', $d['married'] ?? false))> म कोरियन नागरिकसँग विवाहित छु</label>
            </div>
            <div class="mt-3 space-y-1">
                @foreach($targets['checklist'] as $item)
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="checks[]" value="{{ $item }}" @checked(in_array($item, $d['checks'] ?? [], true))> {{ $item }}</label>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="hidden" name="remind" value="0"><input type="checkbox" name="remind" value="1" @checked($profile?->remind ?? true)> म्याद सकिनु १८०, ९०, ३० र ७ दिन अघि सूचना पठाउनुहोस्</label>
        <p class="text-xs text-gray-400">यो विवरण तपाईंले मात्र देख्नुहुन्छ। राहदानी वा ARC नम्बर नलेख्नुहोस्। सूचना फोनमा पाउन <a href="/account/notifications" class="underline">अलर्ट अन गर्नुहोस्</a>।</p>
        <button class="px-5 py-2.5 rounded-lg bg-brand-500 text-white text-sm font-semibold">सुरक्षित गर्नुहोस्</button>
    </form>

    @if($profile)
    <section class="{{ $card }}">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">{{ $timeline['goal']['code'] ?? 'लक्ष्य' }} को तयारी</h2>
        @forelse($readiness as $r)
        <div class="mb-3">
            <div class="flex justify-between gap-2 text-sm text-gray-700 dark:text-gray-200"><span>{{ $r['label'] }}</span><strong>{{ $r['percent'] }}%</strong></div>
            <div class="h-2.5 rounded bg-gray-200 dark:bg-gray-700 overflow-hidden" role="progressbar" aria-label="{{ $r['label'] }}" aria-valuenow="{{ $r['percent'] }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full bg-brand-500" style="width:{{ $r['percent'] }}%"></div></div>
        </div>
        @empty<p class="text-sm text-gray-500">⚙ थिचेर आफ्नो विवरण भर्नुहोस्।</p>@endforelse
        @if($hints->isNotEmpty())
        <div class="rounded-xl border border-gray-100 dark:border-gray-700 p-3 text-sm text-gray-700 dark:text-gray-200"><strong>💡 अबका सुझाव</strong>
            <ul class="list-disc pl-5">@foreach($hints as $hint)<li>{{ $hint }}</li>@endforeach</ul></div>
        @endif
        <p class="text-xs text-gray-400 mt-2">यो तयारी सूची हो, योग्यताको निर्णय होइन। लक्ष्य अंक आधिकारिक शर्तसँग मिलाएर जाँच्नुहोस्।</p>
        <form method="POST" action="/visa/me" class="mt-3" onsubmit="return confirm('तपाईंको भिसा विवरण मेटाउने?')">@csrf @method('DELETE')<button class="text-xs font-semibold text-red-600">मेरो विवरण मेटाउनुहोस्</button></form>
    </section>
    @endif
    @endguest

    @if($quizzes->isNotEmpty())
    <section>
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">भिसा अंक परीक्षण</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($quizzes as $quiz)
            <a href="/visa/test/{{ $quiz->slug }}" class="{{ $card }} block hover:border-brand-500">
                <p class="font-bold text-gray-900 dark:text-white">{{ $quiz->title }}</p>
                <p class="text-xs text-gray-500">{{ count($quiz->questions) }} प्रश्न · आफ्नो अंक हेर्नुहोस् →</p>
            </a>
            @endforeach
        </div>
    </section>
    @endif

    @include('visa._routes')

    <section id="types" x-data="{ group: '' }">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">कोरियाका भिसा</h2>
        <div class="flex flex-wrap gap-2 mb-3">
            @foreach(['' => 'सबै'] + \App\Domains\Visa\Models\VisaType::GROUPS as $key => $name)
            @continue($key !== '' && !$types->contains('group', $key))
            <button type="button" @click="group = @js($key)" :class="group === @js($key) ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'" class="px-4 py-1.5 rounded-full text-sm font-semibold">{{ $name }}</button>
            @endforeach
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($types as $type)
            <a href="/visa/{{ $type->code }}" x-show="!group || group === @js($type->group)" class="{{ $card }} block hover:border-brand-500">
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $type->code }}</p>
                <p class="text-sm text-gray-700 dark:text-gray-200">{{ $type->name_ne }}</p>
                <p class="text-xs text-gray-400">{{ $type->name_ko }}</p>
            </a>
            @endforeach
        </div>
    </section>
</div>
@endsection
