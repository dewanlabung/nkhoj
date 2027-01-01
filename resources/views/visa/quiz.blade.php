@extends('layouts.app')
@section('title', $quiz->title)

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4';
    $field = 'mt-1 w-full min-w-0 rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-sm';
    $steps = collect($quiz->questions)->map(fn ($q, $i) => $q + ['i' => $i])->groupBy(fn ($q) => $q['step'] ?? 'प्रश्नहरू');
    $hasPoints = collect($quiz->questions)->flatMap(fn ($q) => $q['options'] ?? [])->max('points') > 0;
    $conditions = collect($quiz->questions)->contains(fn ($q) => isset($q['min']) || collect($q['options'] ?? [])->contains('block', true));
    // The contract end follows the visa end unless the member says they differ.
    $keys = array_column(array_map(fn ($q, $i) => ['k' => $q['key'] ?? "-$i", 'i' => $i], $quiz->questions, array_keys($quiz->questions)), 'i', 'k');
    [$visaAt, $contractAt] = isset($keys['visa_end'], $keys['contract_end']) ? [$keys['visa_end'], $keys['contract_end']] : [null, null];
    $types = collect($quiz->questions)->contains(fn ($q) => ($q['type'] ?? '') === 'visa') ? \App\Domains\Visa\Models\VisaType::orderBy('sort')->get(['code', 'name_ne']) : collect();
@endphp
<div class="space-y-4" x-data="visaSurvey(@js($quiz->questions), @js((object) $prefill), {{ $steps->count() }}, @js($visaAt), @js($contractAt))">
    <a href="/visa" class="text-sm font-semibold text-brand-600">← भिसा सेन्टर</a>
    <div class="{{ $card }}">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">{{ $quiz->title }}</h1>
        @if($quiz->intro)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1">{{ $quiz->intro }}</p>@endif
        @unless($quiz->is_active)<p class="text-xs font-semibold text-amber-600 mt-2">Preview: members cannot see this test yet.</p>@endunless
        <div class="flex gap-1 mt-3" aria-hidden="true">@foreach($steps as $n => $s)<span class="h-1.5 flex-1 rounded-full" :class="step >= {{ $loop->index }} ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-700'"></span>@endforeach</div>
    </div>
    @if($hasPoints && !$quiz->checked_on)<p class="rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 px-4 py-3 text-sm">⚠ यो अंक तालिका आधिकारिक स्रोतसँग जाँच भएको छैन।</p>@endif
    @if($errors->any())<p role="alert" class="rounded-xl bg-red-50 dark:bg-red-900/20 text-red-700 px-4 py-3 text-sm">{{ $errors->first() }}</p>@endif

    <form method="POST" action="/visa/test/{{ $quiz->slug }}" class="space-y-4" @keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()">
        @csrf
        @foreach($steps as $name => $questions)
        <section x-show="step === {{ $loop->index }}" @if(!$loop->first) x-cloak @endif class="space-y-3" aria-label="{{ $name }}">
            <h2 class="font-bold text-gray-900 dark:text-white">चरण {{ $loop->iteration }} / {{ $steps->count() }} · {{ $name }}</h2>
            @foreach($questions as $q)
            @php $i = $q['i']; $type = $q['type'] ?? 'choice'; @endphp
            <fieldset class="{{ $card }}">
                <legend class="sr-only">{{ $q['text'] }}</legend>
                <p class="font-semibold text-gray-900 dark:text-white mb-2" aria-hidden="true">{{ $q['text'] }}</p>
                @if($type === 'choice' || $type === 'multi')
                <div class="grid sm:grid-cols-2 gap-2">
                    @foreach($q['options'] as $option)
                    @php $value = (string) ($option['value'] ?? $option['label']); @endphp
                    <label class="flex items-center justify-between gap-2 rounded-xl border px-3 py-2.5 min-h-[44px] cursor-pointer text-sm text-gray-700 dark:text-gray-200" :class="isOn({{ $i }}, @js($value)) ? 'border-brand-500' : 'border-gray-200 dark:border-gray-700'">
                        <span class="flex items-center gap-2"><input type="{{ $type === 'multi' ? 'checkbox' : 'radio' }}" name="answers[{{ $i }}]{{ $type === 'multi' ? '[]' : '' }}" value="{{ $value }}" x-model="a[{{ $i }}]"> {{ $option['label'] }}</span>
                        @if($option['points'])<span class="text-xs text-gray-400 whitespace-nowrap">{{ $option['points'] }} अंक</span>@endif
                    </label>
                    @endforeach
                </div>
                @elseif($type === 'visa')
                <select name="answers[{{ $i }}]" x-model="a[{{ $i }}]" aria-label="{{ $q['text'] }}" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}">{{ $t->code }} · {{ $t->name_ne }}</option>@endforeach</select>
                @else
                @if($i === $contractAt)
                <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" class="mt-1" x-model="same" @change="toggleSame()"> मेरो भिसा र श्रम करार (근로계약) एकै दिन सकिन्छ</label>
                @endif
                <input @if($i === $contractAt) x-show="!same" @endif name="answers[{{ $i }}]" x-model="a[{{ $i }}]" aria-label="{{ $q['text'] }}" class="{{ $field }}" @if($type === 'number') type="number" inputmode="numeric" min="0" @elseif($type === 'date') inputmode="numeric" maxlength="10" placeholder="YYYY-MM-DD" @input="dash($event.target, {{ $i }})" @else maxlength="150" @endif>
                @endif
            </fieldset>
            @endforeach
        </section>
        @endforeach

        <div class="sticky bottom-16 md:bottom-4 {{ $card }} shadow-lg space-y-2">
            @if($hasPoints)
            <div class="flex items-center justify-between gap-2" role="status" aria-live="polite">
                <span class="text-sm text-gray-700 dark:text-gray-200">अहिलेसम्मको अंक @if($quiz->pass_score)<span x-show="score >= {{ (int) $quiz->pass_score }}" x-cloak class="font-semibold text-green-600">· आवश्यक अंक पुग्यो{{ $conditions ? ' (अनिवार्य शर्त विश्लेषणमा जाँचिन्छ)' : '' }}</span>@endif</span>
                <span class="text-2xl font-bold text-gray-900 dark:text-white"><span x-text="score">0</span>@if($quiz->pass_score)<span class="text-base text-gray-400"> / {{ $quiz->pass_score }}</span>@endif</span>
            </div>
            @endif
            @auth
            <label x-show="step === last" x-cloak class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="consent" value="1" required class="mt-1"> मेरो उत्तर मेरो भिसा प्रोफाइलमा सुरक्षित गर्न म सहमत छु। यो जहिले पनि मेटाउन सकिन्छ।</label>
            @endauth
            <div class="flex gap-2">
                <button type="button" x-show="step > 0" x-cloak @click="go(-1)" class="flex-1 min-h-[44px] rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">पछाडि</button>
                <button type="button" x-show="step < last" @click="go(1)" class="flex-[2] min-h-[44px] rounded-lg bg-brand-500 text-white text-sm font-semibold">अर्को</button>
                @auth <button x-show="step === last" x-cloak class="flex-[2] min-h-[44px] rounded-lg bg-brand-500 text-white text-sm font-semibold">सुरक्षित गरी विश्लेषण हेर्ने</button>
                @else <a x-show="step === last" x-cloak href="/login" class="flex-[2] min-h-[44px] rounded-lg bg-brand-500 text-white text-sm font-semibold grid place-items-center">सुरक्षित गर्न लगइन गर्नुहोस्</a> @endauth
            </div>
        </div>
    </form>
    <p class="text-xs text-gray-400">@if($quiz->checked_on)अन्तिम जाँच: {{ $quiz->checked_on->format('Y-m-d') }}. @endif @if($quiz->source_url)<a href="{{ $quiz->source_url }}" target="_blank" rel="noopener nofollow" class="underline">आधिकारिक स्रोत</a>. @endif अंक पुगे पनि भिसा पक्का हुँदैन। राहदानी वा ARC नम्बर नलेख्नुहोस्।</p>
</div>
<script>
    function visaSurvey(questions, prefill, count, visaAt, contractAt) {
        return {
            same: contractAt !== null && (!prefill[contractAt] || prefill[contractAt] === prefill[visaAt]),
            init() {
                if (contractAt === null) return;
                if (this.same) this.a[contractAt] = this.a[visaAt];
                this.$watch(() => this.a[visaAt], v => { if (this.same) this.a[contractAt] = v; });
            },
            toggleSame() { this.a[contractAt] = this.same ? this.a[visaAt] : ''; },
            step: 0, last: count - 1,
            // Boxes that can be ticked together start as a list.
            a: questions.map((q, i) => prefill[i] ?? (q.type === 'multi' ? [] : '')),
            go(n) { this.step = Math.max(0, Math.min(this.last, this.step + n)); window.scrollTo({ top: 0 }); },
            isOn(i, v) { return Array.isArray(this.a[i]) ? this.a[i].includes(v) : this.a[i] === v; },
            dash(el, i) { const n = el.value.replace(/\D/g, '').slice(0, 8); this.a[i] = [n.slice(0, 4), n.slice(4, 6), n.slice(6, 8)].filter(Boolean).join('-'); },
            get score() {
                const sums = {}, caps = {};
                questions.forEach((q, i) => {
                    const step = q.step ?? '';
                    if (q.cap !== undefined) caps[step] = q.cap;
                    sums[step] = (sums[step] || 0) + ((q, i) => {
                    const v = this.a[i], options = q.options || [], key = o => String(o.value ?? o.label);
                    if (q.type === 'multi') return options.filter(o => v.includes(key(o))).reduce((n, o) => n + o.points, 0);
                    if (v === '' || v === undefined) return 0;
                    const hit = q.type === 'number' ? options.find(o => (o.min === null || +v >= o.min) && (o.max === null || +v <= o.max)) : options.find(o => key(o) === String(v));
                    return hit ? hit.points : 0;
                    })(q, i);
                });
                return Object.entries(sums).reduce((n, [step, v]) => n + (step in caps ? Math.min(v, caps[step]) : v), 0);
            },
        };
    }
</script>
@endsection
