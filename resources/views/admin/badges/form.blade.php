@extends('layouts.admin')
@section('title', $badge->exists ? 'Edit badge' : 'Add badge')
@section('content')
@include('admin.badges._tabs')
@php
$box = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-3';
$in = 'w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2';
$lb = 'block text-xs font-semibold text-gray-500 mb-1';
$v = fn ($key) => old($key, $badge->$key);
$state = [
    'icon' => $v('icon') ?: 'star', 'shape' => $v('shape') ?: 'circle', 'finish' => $v('finish') ?: 'solid',
    'color' => $v('color') ?: '#6366f1', 'color2' => $v('color2') ?: '#ec4899',
    'rules' => array_values(old('rules', $badge->rules ?? [])), 'levels' => array_values(old('levels', $badge->levels ?? [])),
];
@endphp
<form method="POST" enctype="multipart/form-data" action="/admin/badges{{ $badge->exists ? '/' . $badge->id : '' }}" class="max-w-3xl space-y-4"
    x-data="badgeForm(@js($state), @js($icons), @js(\App\Models\Core\Badge::SHAPES))">
    @csrf
    @if($badge->exists) @method('PUT') @endif

    <div class="{{ $box }}">
        <div class="grid sm:grid-cols-2 gap-3">
            <label><span class="{{ $lb }}">Name</span><input name="name" required maxlength="80" value="{{ $v('name') }}" class="{{ $in }}"></label>
            <label><span class="{{ $lb }}">Nepali name (optional)</span><input name="name_ne" maxlength="80" value="{{ $v('name_ne') }}" class="{{ $in }}"></label>
            <label><span class="{{ $lb }}">Category</span><input name="category" maxlength="60" list="cats" value="{{ $v('category') }}" class="{{ $in }}"><datalist id="cats">@foreach($categories as $c)<option value="{{ $c }}">@endforeach</datalist></label>
            <label><span class="{{ $lb }}">Order (lower shows first)</span><input type="number" min="0" name="sort_order" value="{{ $v('sort_order') }}" class="{{ $in }}"></label>
        </div>
        <label class="block"><span class="{{ $lb }}">Description</span><textarea name="description" maxlength="500" rows="2" class="{{ $in }}">{{ $v('description') }}</textarea></label>
        <label class="block"><span class="{{ $lb }}">How to get it (rules are listed automatically)</span><textarea name="how_to_get" maxlength="500" rows="2" class="{{ $in }}">{{ $v('how_to_get') }}</textarea></label>
    </div>

    <div class="{{ $box }}">
        <h2 class="font-bold text-gray-900 dark:text-white text-sm">Design</h2>
        <div class="grid grid-cols-2 gap-3">
            <div class="rounded-lg bg-gray-50 border border-gray-200 p-4 flex items-center justify-center gap-3"><template x-for="s in [18, 32, 56]" :key="s"><span x-html="preview(s, 'l')"></span></template></div>
            <div class="rounded-lg bg-gray-900 p-4 flex items-center justify-center gap-3"><template x-for="s in [18, 32, 56]" :key="s"><span x-html="preview(s, 'd')"></span></template></div>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach(array_keys($icons) as $key) @continue($key === 'none')
            <button type="button" @click="icon = '{{ $key }}'" :class="icon === '{{ $key }}' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30' : 'border-gray-200 dark:border-gray-700'" class="w-10 h-10 p-2.5 rounded-lg border text-gray-600 dark:text-gray-300" title="{{ $key }}" aria-label="{{ $key }}">{!! $icons[$key] !!}</button>
            @endforeach
        </div>
        <input type="hidden" name="icon" :value="icon">
        <div class="grid sm:grid-cols-4 gap-3">
            <label><span class="{{ $lb }}">Shape</span><select name="shape" x-model="shape" class="{{ $in }}">@foreach(array_keys(\App\Models\Core\Badge::SHAPES) as $s)<option value="{{ $s }}">{{ $s === 'none' ? 'Icon only' : ucfirst($s) }}</option>@endforeach</select></label>
            <label><span class="{{ $lb }}">Finish</span><select name="finish" x-model="finish" class="{{ $in }}">@foreach(\App\Models\Core\Badge::FINISHES as $f)<option value="{{ $f }}">{{ ucfirst($f) }}</option>@endforeach</select></label>
            <label><span class="{{ $lb }}">Main colour</span><input type="color" name="color" x-model="color" class="h-9 w-full"></label>
            <label><span class="{{ $lb }}">Gradient colour</span><input type="color" name="color2" x-model="color2" class="h-9 w-full"></label>
        </div>
        <label class="block"><span class="{{ $lb }}">Or upload your own image (PNG or WebP, up to 512 KB) — replaces the design above</span><input type="file" name="image" accept=".png,.webp" class="text-sm text-gray-500"></label>
        @if($badge->image_path)<label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300"><img src="{{ $badge->imageUrl() }}" alt="" class="w-8 h-8 object-contain"><input type="checkbox" name="remove_image" value="1"> Remove this image</label>@endif
    </div>

    <div class="{{ $box }}">
        <h2 class="font-bold text-gray-900 dark:text-white text-sm">Automatic rules</h2>
        <p class="text-xs text-gray-500">Members who meet these get the badge on their own. Leave empty to give it by hand, on request or by purchase. For “User role is”, enter admin, editor, reporter or reader.</p>
        <template x-for="(rule, i) in rules" :key="i">
            <div class="flex gap-2">
                <select :name="`rules[${i}][metric]`" x-model="rule.metric" class="{{ $in }}">@foreach($metrics as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                <input :name="`rules[${i}][value]`" x-model="rule.value" required maxlength="40" placeholder="Value" class="{{ $in }} !w-32">
                <button type="button" @click="rules.splice(i, 1)" class="text-red-600 px-2" aria-label="Remove condition">✕</button>
            </div>
        </template>
        <button type="button" @click="rules.length < 8 && rules.push({ metric: 'posts', value: '1' })" class="text-sm font-semibold text-indigo-600">+ Add condition</button>
        <div class="grid sm:grid-cols-2 gap-3">
            <label><span class="{{ $lb }}">Members need</span><select name="rule_match" class="{{ $in }}"><option value="all" @selected($v('rule_match') !== 'any')>All conditions</option><option value="any" @selected($v('rule_match') === 'any')>Any condition</option></select></label>
            <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300 sm:mt-5"><input type="checkbox" name="keep_earned" value="1" @checked($v('keep_earned'))> Keep the badge if they stop qualifying</label>
        </div>
        <h3 class="font-semibold text-gray-900 dark:text-white text-sm pt-2">Levels</h3>
        <p class="text-xs text-gray-500">Up to 5. The numbers replace the value of the first condition.</p>
        <template x-for="(level, i) in levels" :key="i">
            <div class="flex gap-2 items-center">
                <input :name="`levels[${i}][name]`" x-model="level.name" required maxlength="30" placeholder="Name" class="{{ $in }}">
                <input type="number" min="1" :name="`levels[${i}][threshold]`" x-model="level.threshold" required placeholder="Needed" class="{{ $in }} !w-32">
                <input type="color" :name="`levels[${i}][color]`" x-model="level.color" class="h-9 w-12" aria-label="Level colour">
                <button type="button" @click="levels.splice(i, 1)" class="text-red-600 px-2" aria-label="Remove level">✕</button>
            </div>
        </template>
        <button type="button" @click="levels.length < 5 && levels.push({ name: '', threshold: '', color: '#b45309' })" class="text-sm font-semibold text-indigo-600">+ Add level</button>
    </div>

    <div class="{{ $box }}">
        <h2 class="font-bold text-gray-900 dark:text-white text-sm">Requests and selling</h2>
        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300"><input type="checkbox" name="requestable" value="1" @checked($v('requestable'))> Members can apply for it</label>
        <label class="block"><span class="{{ $lb }}">What applicants should send</span><input name="request_hint" maxlength="300" value="{{ $v('request_hint') }}" class="{{ $in }}"></label>
        <div class="grid sm:grid-cols-2 gap-3">
            <label><span class="{{ $lb }}">Price in wallet coins (0 = not sold)</span><input type="number" min="0" name="price_coins" value="{{ $v('price_coins') ?: 0 }}" class="{{ $in }}"></label>
            <label><span class="{{ $lb }}">Lasts this many days (0 = for life)</span><input type="number" min="0" name="duration_days" value="{{ $v('duration_days') ?: 0 }}" class="{{ $in }}"></label>
        </div>
    </div>

    <div class="{{ $box }}">
        <h2 class="font-bold text-gray-900 dark:text-white text-sm">Messages and display</h2>
        <label class="block"><span class="{{ $lb }}">Award message — you can use {badge_name}, {full_name}, {username}, {site_name}</span><input name="award_message" maxlength="300" value="{{ $v('award_message') }}" class="{{ $in }}"></label>
        <label class="block"><span class="{{ $lb }}">Removal message</span><input name="removal_message" maxlength="300" value="{{ $v('removal_message') }}" class="{{ $in }}"></label>
        @foreach(['is_active' => 'Active', 'notify_award' => 'Notify members when they get it', 'notify_removal' => 'Notify members when they lose it', 'always_show' => 'Always show beside the name (staff badges; cannot be hidden or sold)', 'is_surprise' => 'Surprise: hidden until someone earns it'] as $key => $label)
        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300"><input type="checkbox" name="{{ $key }}" value="1" @checked($v($key))> {{ $label }}</label>
        @endforeach
    </div>

    <button class="px-6 py-2.5 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save badge</button>
</form>
@endsection
@push('head')
<script>
function badgeForm(state, icons, shapes) {
    return {
        ...state,
        preview(size, tone) {
            const path = shapes[this.shape], id = `p${tone}${size}`;
            const fill = { solid: this.color, soft: this.color, outline: 'none', gradient: `url(#${id})` }[this.finish];
            const ink = path && (this.finish === 'solid' || this.finish === 'gradient') ? '#fff' : this.color;
            const [at, w] = path ? [8, 16] : [2, 28];
            const icon = (icons[this.icon] || '').replace('<svg ', `<svg x="${at}" y="${at}" width="${w}" height="${w}" `);
            const extra = this.finish === 'soft' ? 'fill-opacity="0.18"' : this.finish === 'outline' ? `stroke="${this.color}" stroke-width="2"` : '';
            return `<svg width="${size}" height="${size}" viewBox="0 0 32 32" style="color:${ink}"><defs><linearGradient id="${id}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${this.color}"/><stop offset="1" stop-color="${this.color2}"/></linearGradient></defs>${path ? `<path d="${path}" fill="${fill}" ${extra}/>` : ''}${icon}</svg>`;
        },
    };
}
</script>
@endpush
