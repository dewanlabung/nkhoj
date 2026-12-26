@extends('layouts.app')
@section('title', $badge->name . ' badge')
@section('content')
<div class="max-w-md mx-auto space-y-4">
    @include('badges._flash')
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6 text-center space-y-3">
        <x-badge-icon :badge="$badge" :level="$held->level ?? 0" :size="96" />
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">{{ $badge->name }} {{ $badge->levelName($held->level ?? 0) }}</h1>
        @if($badge->description)<p class="text-sm text-gray-600 dark:text-gray-300">{{ $badge->description }}</p>@endif
        <p class="text-xs text-gray-400">Held by {{ number_format($holders) }} {{ \Illuminate\Support\Str::plural('member', $holders) }}</p>
        @if($held)<p class="text-sm font-semibold text-green-600">You have this badge @if($held->expires_at)until {{ $held->expires_at->format('j F Y') }}@endif</p>@endif

        <div class="text-left text-sm text-gray-600 dark:text-gray-300 border-t border-gray-100 dark:border-gray-700 pt-3 space-y-1">
            <h2 class="font-bold text-gray-900 dark:text-white">How to get it</h2>
            @if($badge->how_to_get)<p>{{ $badge->how_to_get }}</p>@endif
            @if($badge->rules)
            <ul class="list-disc pl-5">
                @foreach($badge->rules as $i => $r)
                <li>{{ $metrics[$r['metric']] }}@if($r['metric'] === 'role') {{ $r['value'] }}@elseif($i === 0 && $badge->levels): {{ collect($badge->levels)->map(fn ($l) => $l['name'] . ' ' . number_format($l['threshold']))->join(', ') }}@else: at least {{ number_format((int) $r['value']) }}@endif</li>
                @endforeach
            </ul>
            @if(count($badge->rules) > 1)<p class="text-xs text-gray-400">{{ $badge->rule_match === 'any' ? 'Any one of these is enough.' : 'All of these are needed.' }}</p>@endif
            @elseif(!$badge->how_to_get)
            <p>Given by the team{{ $canRequest ? ', on request' : '' }}.</p>
            @endif
        </div>

        @if($progress)
        <div>
            <div class="h-2 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden"><div class="h-full bg-brand-500" style="width:{{ (int) (100 * $progress['now'] / $progress['target']) }}%"></div></div>
            <p class="text-xs text-gray-500 mt-1">{{ $progress['now'] }} / {{ $progress['target'] }} {{ $progress['metric'] }} to {{ $progress['label'] }}</p>
        </div>
        @endif

        @if($canBuy)
        @auth
        <form method="POST" action="/badges/{{ $badge->id }}/buy" onsubmit="return confirm('Spend {{ $badge->price_coins }} coins?')">
            @csrf
            <button class="w-full py-2.5 rounded-lg bg-amber-500 text-white font-semibold text-sm">{{ $held ? 'Renew' : 'Buy' }} for {{ number_format($badge->price_coins) }} coins{{ $badge->duration_days ? " · {$badge->duration_days} days" : '' }}</button>
            <p class="text-xs text-gray-400 mt-1">You have {{ number_format($coins) }} coins.</p>
        </form>
        @endauth
        @endif

        <button type="button" class="text-sm font-semibold text-brand-600" data-url="{{ url('/badges/' . $badge->id) }}"
            onclick="navigator.share ? navigator.share({ url: this.dataset.url }).catch(() => {}) : navigator.clipboard.writeText(this.dataset.url).then(() => this.textContent = 'Link copied')">Share this badge</button>
    </div>

    @if($canRequest)
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        @guest
        <a href="/login" class="text-sm font-semibold text-brand-600">Sign in to apply for this badge</a>
        @else
        @if($pending)
        <p class="text-sm text-gray-500">Your request is waiting for review.</p>
        @else
        <form method="POST" action="/badges/{{ $badge->id }}/request" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <h2 class="font-bold text-gray-900 dark:text-white text-sm">Apply for this badge</h2>
            @if($badge->request_hint)<p class="text-xs text-gray-500">{{ $badge->request_hint }}</p>@endif
            <textarea name="note" required maxlength="1000" rows="3" class="w-full rounded-lg border-gray-200 dark:bg-gray-700 dark:border-gray-600 text-sm" placeholder="Tell us why">{{ old('note') }}</textarea>
            <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="text-xs w-full">
            <p class="text-xs text-gray-400">Up to 3 files, 4 MB each. Only admins see them, and they are deleted 30 days after the decision.</p>
            <button class="w-full py-2.5 rounded-lg bg-brand-500 text-white font-semibold text-sm">Send request</button>
        </form>
        @endif
        @endguest
    </div>
    @endif
    <a href="/badges" class="block text-center text-sm text-gray-500">All badges</a>
</div>
@endsection
