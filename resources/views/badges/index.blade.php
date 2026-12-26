@extends('layouts.app')
@section('title', 'Badges')
@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Badges</h1>
            <p class="text-sm text-gray-500">Earn them, ask for them, and show them beside your name.</p>
        </div>
        @auth<a href="/my-badges" class="text-sm font-semibold text-brand-600 whitespace-nowrap">My badges</a>@endauth
    </div>
    @include('badges._flash')
    @forelse($groups as $category => $badges)
    <section>
        <h2 class="text-sm font-bold text-gray-500 uppercase tracking-widest mb-3">{{ $category }}</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            @foreach($badges as $badge)
            @php $row = $held->get($badge->id); $p = $progress->get($badge->id); @endphp
            <a href="/badges/{{ $badge->id }}" class="bg-white dark:bg-gray-800 rounded-xl border {{ $row ? 'border-brand-400' : 'border-gray-100 dark:border-gray-700' }} shadow-sm p-4 text-center">
                <x-badge-icon :badge="$badge" :level="$row->level ?? 0" :size="56" />
                <p class="font-bold text-sm text-gray-900 dark:text-white mt-2">{{ $badge->name }} @if($row)<span class="text-brand-600">✓</span>@endif</p>
                @if($row && $badge->levelName($row->level))<p class="text-xs text-gray-500">{{ $badge->levelName($row->level) }}</p>@endif
                @if($p)
                <div class="h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden mt-2"><div class="h-full bg-brand-500" style="width:{{ (int) (100 * $p['now'] / $p['target']) }}%"></div></div>
                <p class="text-[11px] text-gray-400 mt-1">{{ $p['now'] }} / {{ $p['target'] }} to {{ $p['label'] }}</p>
                @endif
            </a>
            @endforeach
        </div>
    </section>
    @empty
    <p class="text-center text-gray-400 py-16">No badges yet.</p>
    @endforelse
</div>
@endsection
