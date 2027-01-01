{{-- The survey itself: used on its own page and inside a dialog. --}}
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
    $inDialog ??= false;
    // After a full reload (no script), what was typed comes back and the wrong answer is shown.
    foreach ((array) old('answers', []) as $i => $value) { $prefill[$i] = $value; }
    $startErrors = [];
    foreach ($errors->getMessages() as $key => $list) {
        if (preg_match('/^answers\.(\d+)$/', $key, $m)) { $startErrors[(int) $m[1]] = $list[0]; }
    }
@endphp
<div x-data="visaSurvey(@js($quiz->questions), @js((object) $prefill), {{ $steps->count() }}, @js($visaAt), @js($contractAt), @js((object) $startErrors))">
    <form method="POST" action="/visa/test/{{ $quiz->slug }}" class="space-y-4" novalidate @submit.prevent="send($el)" @keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()">
        @csrf
        <div class="flex gap-1" aria-hidden="true">@foreach($steps as $s)<span class="h-1.5 flex-1 rounded-full" :class="step >= {{ $loop->index }} ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-700'"></span>@endforeach</div>
        @foreach($steps as $name => $questions)
        <section x-show="step === {{ $loop->index }}" @if(!$loop->first) x-cloak @endif class="space-y-3" aria-label="{{ $name }}">
            <h2 class="font-bold text-gray-900 dark:text-white">चरण {{ $loop->iteration }} / {{ $steps->count() }} · {{ $name }}</h2>
            @foreach($questions as $q)
            @php $i = $q['i']; $type = $q['type'] ?? 'choice'; @endphp
            <fieldset class="{{ $card }}" :class="errors[{{ $i }}] && '!border-red-500'" data-q="{{ $i }}">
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
                @php $money = in_array($q['key'] ?? '', ['income', 'assets', 'investment', 'home_deposit'], true); @endphp
                <input @if($i === $contractAt) x-show="!same" @endif name="answers[{{ $i }}]" x-model="a[{{ $i }}]" aria-label="{{ $q['text'] }}" class="{{ $field }}" @if($type === 'number') inputmode="numeric" maxlength="15" @input="digits({{ $i }})" @elseif($type === 'date') inputmode="numeric" maxlength="10" placeholder="YYYY-MM-DD" @input="dash($event.target, {{ $i }})" @else maxlength="150" @endif>
                @if($money)
                <p class="mt-1 text-xs text-gray-500">만원 मा लेख्नुहोस्: ५० लाख वन = 500<span x-show="/^\d+$/.test(a[{{ $i }}])" x-text="' · तपाईंको: ' + (a[{{ $i }}] * 10000).toLocaleString('en-US') + ' वन'"></span></p>
                <p x-show="+a[{{ $i }}] >= 100000" x-cloak class="mt-1 text-xs text-amber-700 dark:text-amber-300">धेरै ठूलो रकम देखियो। वनमा लेख्नुभएको हो?
                    <button type="button" class="underline font-semibold" @click="a[{{ $i }}] = String(Math.round(a[{{ $i }}] / 10000)); check({{ $i }})">만원 मा बदल्ने</button></p>
                @endif
                @endif
                <p x-show="errors[{{ $i }}]" x-text="errors[{{ $i }}]" x-cloak role="alert" class="mt-1 text-sm text-red-600"></p>
            </fieldset>
            @endforeach
        </section>
        @endforeach

        <div class="sticky {{ $inDialog ? 'bottom-0' : 'bottom-16 md:bottom-4' }} {{ $card }} shadow-lg space-y-2">
            <p x-show="message" x-text="message" x-cloak role="alert" class="text-sm font-semibold text-red-600"></p>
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
                @auth <button x-show="step === last" x-cloak :disabled="busy" class="flex-[2] min-h-[44px] rounded-lg bg-brand-500 text-white text-sm font-semibold">सुरक्षित गरी विश्लेषण हेर्ने</button>
                @else <a x-show="step === last" x-cloak href="/login" class="flex-[2] min-h-[44px] rounded-lg bg-brand-500 text-white text-sm font-semibold grid place-items-center">सुरक्षित गर्न लगइन गर्नुहोस्</a> @endauth
            </div>
        </div>
    </form>
</div>
@once
<script>
    function visaSurvey(questions, prefill, count, visaAt, contractAt, startErrors) {
        const ranges = @js(\App\Domains\Visa\Services\VisaSurvey::NUMBERS);
        const at = key => questions.findIndex(q => q.key === key);
        // Nepali digits, commas and spaces are fine to type.
        const plain = v => String(v).replace(/[०-९]/g, d => '०१२३४५६७८९'.indexOf(d)).replace(/[,\s]/g, '');
        return {
            errors: startErrors, message: '', busy: false,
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
            stepOf(i) { return [...new Set(questions.map(q => q.step ?? ''))].indexOf(questions[i].step ?? ''); },
            top() { const d = this.$root.closest('dialog'); d ? d.scrollTop = 0 : window.scrollTo({ top: 0 }); },
            go(n) {
                // Nothing moves forward past a wrong answer, and nothing typed is lost.
                if (n > 0 && !this.checkStep(this.step)) return;
                this.step = Math.max(0, Math.min(this.last, this.step + n)); this.top();
            },
            checkStep(s) { return questions.map((q, i) => this.stepOf(i) === s ? this.check(i) : true).every(Boolean); },
            check(i) {
                const q = questions[i], v = this.a[i];
                let error = '';
                if (v !== '' && q.type === 'number') {
                    const [min, max] = ranges[q.key] ?? [0, 999999999];
                    if (!/^\d+$/.test(v) || +v < min || +v > max) error = `${min} देखि ${max.toLocaleString('en-US')} सम्मको पूरा संख्या लेख्नुहोस्।`;
                }
                if (v !== '' && q.type === 'date') {
                    const d = new Date(v);
                    if (!/^\d{4}-\d{2}-\d{2}$/.test(v) || isNaN(d) || d.toISOString().slice(0, 10) !== v || v <= '1990-01-01' || v >= '2100-01-01') error = 'मिति YYYY-MM-DD जस्तै लेख्नुहोस् (जस्तै 2030-01-31)।';
                    const start = { visa_end: 'visa_start', contract_end: 'contract_start' }[q.key];
                    if (!error && start && this.a[at(start)] && v < this.a[at(start)]) error = `सकिने मिति सुरु मिति (${this.a[at(start)]}) भन्दा पछि हुनुपर्छ।`;
                }
                error ? this.errors[i] = error : delete this.errors[i];
                return !error;
            },
            digits(i) { this.a[i] = plain(this.a[i]); delete this.errors[i]; },
            show(i) {
                this.step = this.stepOf(i);
                this.$nextTick(() => this.$root.querySelector(`[data-q="${i}"]`)?.scrollIntoView({ block: 'center' }));
            },
            async send(form) {
                this.message = '';
                for (let s = 0; s <= this.last; s++) if (!this.checkStep(s)) return this.show(+Object.keys(this.errors)[0]);
                this.busy = true;
                const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } }).catch(() => null);
                const j = r ? await r.json().catch(() => ({})) : {};
                if (r?.ok && j.redirect) return window.location.assign(j.redirect);
                this.busy = false;
                for (const [key, list] of Object.entries(j.errors ?? {})) if (key.startsWith('answers.')) this.errors[+key.split('.')[1]] = list[0];
                const first = Object.keys(this.errors)[0];
                this.message = j.errors ? Object.values(j.errors)[0][0] : 'सुरक्षित भएन। इन्टरनेट जाँचेर फेरि थिच्नुहोस्; तपाईंले भरेको कुरा यहीँ छ।';
                if (first !== undefined) this.show(+first);
            },
            isOn(i, v) { return Array.isArray(this.a[i]) ? this.a[i].includes(v) : this.a[i] === v; },
            dash(el, i) { delete this.errors[i]; const n = plain(el.value).replace(/\D/g, '').slice(0, 8); this.a[i] = [n.slice(0, 4), n.slice(4, 6), n.slice(6, 8)].filter(Boolean).join('-'); },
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
@endonce
