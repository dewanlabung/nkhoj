{{-- Badges beside a member's name. $place must be switched on in Admin → Badges → Settings. --}}
@props(['user', 'place', 'size' => 18])
@php
$_service = app(\App\Services\Badges\BadgeService::class);
$_settings = $_service->settings();
$_rows = $user && in_array($place, $_settings['places']) ? $_service->beside($user->id) : collect();
@endphp
@if($_rows->isNotEmpty())
<a href="/profile/{{ $user->username }}/badges" class="inline-flex items-center gap-1 align-middle" aria-label="{{ $user->name }}’s badges">
    @foreach($_rows->take($_settings['max']) as $_row)
    <x-badge-icon :badge="$_row->badge" :level="$_row->level" :size="$size" />
    @endforeach
    @if($_rows->count() > $_settings['max'])
    <span class="text-[10px] font-bold text-gray-500 bg-gray-100 dark:bg-gray-700 rounded-full px-1.5">+{{ $_rows->count() - $_settings['max'] }}</span>
    @endif
</a>
@endif
