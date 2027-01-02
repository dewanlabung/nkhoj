@extends('layouts.admin')
@section('title', 'Visa path rules')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800';
    $blank = new \App\Domains\Visa\Models\VisaRule(['status' => 'conditional', 'is_active' => true, 'min_months' => 0]);
@endphp
<div class="space-y-3">
    <a href="/admin/visa" class="text-sm text-gray-500">← Visa center</a>
    @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
    <p class="text-sm text-gray-500">Members see every rule that is switched on. A rule with no checked date is shown with a "not checked" warning; switch a rule off to hide it. Condition lines like <code>kiip &gt;= 5 | KIIP तह ५</code> are tested against the member's answers ({{ implode(', ', \App\Domains\Visa\Models\VisaRule::FACTS) }}). Other lines are shown for the member to judge.</p>
    @foreach($rules->prepend($blank) as $rule)
    <details class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3">
        <summary class="cursor-pointer text-sm text-gray-800 dark:text-gray-200">
            @if($rule->exists)<strong>{{ $rule->from_code }} → {{ $rule->to_code }}</strong> · {{ $rule->status }} · {{ $rule->min_months }} months · <span class="{{ $rule->checked_on ? 'text-gray-400' : 'text-amber-600' }}">{{ $rule->checked_on ? 'checked ' . $rule->checked_on->format('Y-m-d') : 'not checked (shown with a warning)' }}</span>
            @else<strong class="text-indigo-600">+ New rule</strong>@endif
        </summary>
        <form method="POST" action="/admin/visa/rules{{ $rule->exists ? '/' . $rule->id : '' }}" class="mt-3 space-y-3">
            @csrf
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach(['from_code' => 'From', 'to_code' => 'To'] as $name => $label)
                <label class="text-xs font-semibold text-gray-500">{{ $label }}<select name="{{ $name }}" required class="{{ $field }}"><option value="">—</option>@foreach($codes as $code)<option value="{{ $code }}" @selected($rule->{$name} === $code)>{{ $code }}</option>@endforeach</select></label>
                @endforeach
                <label class="text-xs font-semibold text-gray-500">Status<select name="status" class="{{ $field }}">@foreach(\App\Domains\Visa\Models\VisaRule::STATUSES as $k => $v)<option value="{{ $k }}" @selected($rule->status === $k)>{{ $v }}</option>@endforeach</select></label>
                <label class="text-xs font-semibold text-gray-500">Minimum months<input type="number" min="0" max="600" name="min_months" value="{{ $rule->min_months }}" required class="{{ $field }}"></label>
            </div>
            <label class="block text-xs font-semibold text-gray-500">Conditions, one per line<textarea name="conditions" rows="4" class="{{ $field }}">{{ $rule->conditions }}</textarea></label>
            <div class="grid sm:grid-cols-2 gap-3">
                <label class="text-xs font-semibold text-gray-500">Official source link<input type="url" name="source_url" value="{{ $rule->source_url }}" class="{{ $field }}"></label>
                <label class="text-xs font-semibold text-gray-500">Checked against the source on<input type="date" name="checked_on" value="{{ $rule->checked_on?->format('Y-m-d') }}" class="{{ $field }}"></label>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="is_active" value="1" @checked($rule->is_active)> Switched on</label>
            <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save</button>
        </form>
        @if($rule->exists)<form method="POST" action="/admin/visa/rules/{{ $rule->id }}" onsubmit="return confirm('Delete this rule?')" class="mt-2">@csrf @method('DELETE')<button class="text-xs font-semibold text-red-600">Delete rule</button></form>@endif
    </details>
    @endforeach
</div>
@endsection
