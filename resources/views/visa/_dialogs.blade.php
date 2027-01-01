{{-- Three separate dialogs, each its own form and error bag, so saving one never touches another. --}}
@php
    $field = 'mt-1 w-full min-w-0 rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-sm';
    $label = 'block text-xs font-semibold text-gray-500 min-w-0';
    $box = 'm-auto w-[calc(100%-1.5rem)] max-w-lg max-h-[85vh] rounded-2xl p-0 bg-white dark:bg-gray-800 backdrop:bg-black/50';
    $save = 'w-full px-5 py-2.5 rounded-lg bg-brand-500 text-white text-sm font-semibold';
    $d = $profile?->details ?? [];
    $stages = $d['stages'] ?? [];
    $date = fn (string $name, string $text, ?string $value) => ['name' => $name, 'text' => $text, 'value' => $value];
    $head = fn (string $key, string $title) => '<div class="flex items-center justify-between gap-2"><h2 id="h-' . $key . '" class="font-bold text-gray-900 dark:text-white">' . e($title) . '</h2><button type="button" onclick="this.closest(\'dialog\').close()" aria-label="बन्द गर्नुहोस्" class="text-2xl leading-none text-gray-500">×</button></div>';
@endphp

<dialog id="dlg-dates" class="{{ $box }}" aria-labelledby="h-dates" @if($errors->dates->any()) data-reopen @endif>
    <form method="POST" action="/visa/dates" class="p-4 space-y-3">
        @csrf @method('PUT')
        {!! $head('dates', 'भिसा र करारको मिति') !!}
        @if($errors->dates->any())<p role="alert" class="text-sm text-red-600">{{ $errors->dates->first() }}</p>@endif
        @foreach(['visa_end' => 'भिसा सकिने मिति · 체류기간 만료일', 'contract_end' => 'श्रम करार सकिने मिति · 근로계약 만료일'] as $name => $text)
        <label class="{{ $label }}">{{ $text }} (वर्ष-महिना-दिन)<input name="{{ $name }}" value="{{ old($name, $profile?->{$name}?->format('Y-m-d')) }}" inputmode="numeric" maxlength="10" placeholder="YYYY-MM-DD" pattern="\d{4}-\d{2}-\d{2}" oninput="visaDash(this)" class="{{ $field }}"></label>
        @endforeach
        <details>
            <summary class="cursor-pointer text-xs font-semibold text-brand-600">सुरु मिति (वैकल्पिक, गोलो चार्टको अनुपातका लागि)</summary>
            <div class="grid grid-cols-2 gap-2 mt-2">
                @foreach(['visa_start' => 'भिसा सुरु', 'contract_start' => 'करार सुरु'] as $name => $text)
                <label class="{{ $label }}">{{ $text }}<input name="{{ $name }}" value="{{ old($name, $profile?->{$name}?->format('Y-m-d')) }}" inputmode="numeric" maxlength="10" placeholder="YYYY-MM-DD" pattern="\d{4}-\d{2}-\d{2}" oninput="visaDash(this)" class="{{ $field }}"></label>
                @endforeach
            </div>
        </details>
        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="hidden" name="mismatch" value="0"><input type="checkbox" name="mismatch" value="1" class="mt-1" @checked(old('mismatch', $d['mismatch'] ?? false))> मेरो श्रम करार र भिसाको म्याद मिल्दैन</label>
        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="hidden" name="remind" value="0"><input type="checkbox" name="remind" value="1" class="mt-1" @checked($profile?->remind ?? true)> सकिनु १८०, ९०, ३० र ७ दिन अघि सूचना पठाउनुहोस्</label>
        <button class="{{ $save }}">मिति सुरक्षित गर्नुहोस्</button>
    </form>
</dialog>

<dialog id="dlg-goal" class="{{ $box }}" aria-labelledby="h-goal" @if($errors->goal->any()) data-reopen @endif>
    <form method="POST" action="/visa/goal" class="p-4 space-y-3">
        @csrf @method('PUT')
        {!! $head('goal', 'भिसा यात्रा र लक्ष्य') !!}
        @if($errors->goal->any())<p role="alert" class="text-sm text-red-600">{{ $errors->goal->first() }}</p>@endif
        @foreach(['visa_code' => ['अहिलेको भिसा · 체류자격', $profile?->visa_code], 'goal_code' => ['लक्ष्य भिसा · 목표 체류자격', $d['goal_code'] ?? null]] as $name => [$text, $value])
        <label class="{{ $label }}">{{ $text }}<select name="{{ $name }}" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected(old($name, $value) === $t->code)>{{ $t->code }} · {{ $t->name_ne }}</option>@endforeach</select></label>
        @endforeach
        <div class="grid grid-cols-2 gap-2">
            <label class="{{ $label }}">कोरिया प्रवेश (वैकल्पिक)<input name="entry_date" value="{{ old('entry_date', $d['entry_date'] ?? (isset($stages[0]) ? $stages[0]['start'] . '-01' : '')) }}" inputmode="numeric" maxlength="10" placeholder="YYYY-MM-DD" oninput="visaDash(this)" class="{{ $field }}"></label>
            <label class="{{ $label }}">लक्ष्य महिना<input name="goal_date" value="{{ old('goal_date', $d['goal_date'] ?? '') }}" inputmode="numeric" maxlength="7" placeholder="YYYY-MM" oninput="visaDash(this)" class="{{ $field }}"></label>
        </div>
        <fieldset class="space-y-3">
            <legend class="text-sm font-bold text-gray-900 dark:text-white">कोरिया आएदेखिको भिसा</legend>
            @for($i = 0; $i < min(max(3, count($stages) + 1), \App\Domains\Visa\Http\Controllers\VisaController::MAX_STAGES); $i++)
            @php $stage = old("stages.$i", $stages[$i] ?? []); @endphp
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 p-2">
                <label class="{{ $label }}">भिसा {{ $i + 1 }}<select name="stages[{{ $i }}][code]" class="{{ $field }}"><option value="">—</option>@foreach($types as $t)<option value="{{ $t->code }}" @selected(($stage['code'] ?? '') === $t->code)>{{ $t->code }}</option>@endforeach</select></label>
                <div class="grid grid-cols-2 gap-2 mt-2">
                    @foreach(['start' => 'सुरु', 'end' => 'अन्त्य'] as $key => $text)
                    <label class="{{ $label }}">{{ $text }}<input name="stages[{{ $i }}][{{ $key }}]" value="{{ $stage[$key] ?? '' }}" inputmode="numeric" maxlength="7" placeholder="YYYY-MM" oninput="visaDash(this)" class="{{ $field }}"></label>
                    @endforeach
                </div>
            </div>
            @endfor
        </fieldset>
        <button class="{{ $save }}">यात्रा सुरक्षित गर्नुहोस्</button>
    </form>
</dialog>

<dialog id="dlg-readiness" class="{{ $box }}" aria-labelledby="h-readiness" @if($errors->readiness->any()) data-reopen @endif>
    <form method="POST" action="/visa/readiness" class="p-4 space-y-3">
        @csrf @method('PUT')
        {!! $head('readiness', 'तयारीको विवरण') !!}
        @if($errors->readiness->any())<p role="alert" class="text-sm text-red-600">{{ $errors->readiness->first() }}</p>@endif
        <label class="{{ $label }}">कुन वर्षको?<select name="year" class="{{ $field }}">@for($y = now('Asia/Seoul')->year; $y >= now('Asia/Seoul')->year - 8; $y--)<option value="{{ $y }}">{{ $y }}</option>@endfor</select></label>
        <p class="text-xs text-gray-400">पुरानो वर्ष छान्दा चार्टमा मात्र थपिन्छ।</p>
        <div class="grid grid-cols-2 gap-2 items-end">
            @foreach(['income' => 'वार्षिक आम्दानी (만원)', 'income_target' => 'आम्दानी लक्ष्य (만원)', 'assets' => 'सम्पत्ति (만원)', 'assets_target' => 'सम्पत्ति लक्ष्य (만원)', 'kiip' => 'KIIP तह (0–5)', 'topik' => 'TOPIK तह (0–6)', 'volunteer' => 'स्वयंसेवा घण्टा', 'volunteer_target' => 'घण्टा लक्ष्य', 'age' => 'उमेर'] as $name => $text)
            <label class="{{ $label }}">{{ $text }}<input type="number" inputmode="numeric" min="0" name="{{ $name }}" value="{{ old($name, $d[$name] ?? '') }}" class="{{ $field }}"></label>
            @endforeach
            <label class="{{ $label }}">शिक्षा<select name="degree" class="{{ $field }}"><option value="">—</option>@foreach(\App\Domains\Visa\Services\VisaProgress::DEGREES as $k => $v)<option value="{{ $k }}" @selected((string) old('degree', $d['degree'] ?? '') === (string) $k)>{{ $v }}</option>@endforeach</select></label>
        </div>
        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="hidden" name="married" value="0"><input type="checkbox" name="married" value="1" class="mt-1" @checked(old('married', $d['married'] ?? false))> म कोरियन नागरिकसँग विवाहित छु</label>
        @foreach($targets['checklist'] as $item)
        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="checks[]" value="{{ $item }}" class="mt-1" @checked(in_array($item, $d['checks'] ?? [], true))> {{ $item }}</label>
        @endforeach
        <p class="text-xs text-gray-400">यो विवरण तपाईंले मात्र देख्नुहुन्छ। राहदानी वा ARC नम्बर नलेख्नुहोस्।</p>
        <button class="{{ $save }}">विवरण सुरक्षित गर्नुहोस्</button>
    </form>
</dialog>

<script>
    function visaOpen(key) { document.getElementById('dlg-' + key).showModal(); }
    // Puts the dashes in while a date is typed, on any phone keyboard.
    function visaDash(el) {
        const n = el.value.replace(/\D/g, '').slice(0, el.maxLength === 7 ? 6 : 8);
        el.value = [n.slice(0, 4), n.slice(4, 6), n.slice(6, 8)].filter(Boolean).join('-');
    }
    document.querySelectorAll('dialog[data-reopen]').forEach(d => d.showModal());
</script>
