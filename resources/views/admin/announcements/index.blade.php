@extends('layouts.admin')
@section('title', 'Announcements')
@section('content')
@php
    $cards = [
        ['Total Announcements', $stats['total'], 'text-gray-500', 'M11 5.9V19a1.8 1.8 0 01-3.4.6L5.4 13.7M18 13a3 3 0 100-6M5.4 13.7A4 4 0 017 6h1.8c4.1 0 7.6-1.2 9.2-3v14c-1.6-1.8-5.1-3-9.2-3H7a4 4 0 01-1.6-.3z'],
        ['Active', $stats['active'], 'text-emerald-600', 'M12 13a1 1 0 100-2 1 1 0 000 2zM8.5 15.5a5 5 0 010-7M15.5 8.5a5 5 0 010 7M5.6 18.4a9 9 0 010-12.8M18.4 5.6a9 9 0 010 12.8'],
        ['Scheduled', $stats['scheduled'], 'text-sky-600', 'M8 3v4M16 3v4M4 10h16M11 21H6a2 2 0 01-2-2V7a2 2 0 012-2h12a2 2 0 012 2v4M17.5 21a3.5 3.5 0 100-7 3.5 3.5 0 000 7zM17.5 16v1.5l1 1'],
        ['Expired', $stats['expired'], 'text-amber-500', 'M8 3v4M16 3v4M4 10h11M9 5h9a2 2 0 012 2v11M18.8 20.8c-.2.1-.5.2-.8.2H6a2 2 0 01-2-2V7c0-.6.3-1.1.7-1.5M3 3l18 18'],
    ];
    $status = [
        'active'    => ['bg-emerald-50 text-emerald-700', $cards[1][3]],
        'scheduled' => ['bg-sky-50 text-sky-700', 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2'],
        'expired'   => ['bg-amber-50 text-amber-700', 'M12 21a9 9 0 100-18 9 9 0 000 18zM9 9l6 6M15 9l-6 6'],
    ];
    $types = [
        'info'    => ['text-sky-600', 'bg-sky-50 text-sky-700', 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 11v5M12 8h.01'],
        'success' => ['text-emerald-600', 'bg-emerald-50 text-emerald-700', 'M12 21a9 9 0 100-18 9 9 0 000 18zM8.5 12l2.5 2.5 4.5-5'],
        'warning' => ['text-amber-500', 'bg-amber-50 text-amber-700', 'M12 3l10 18H2L12 3zM12 10v5M12 18h.01'],
        'danger'  => ['text-rose-600', 'bg-rose-50 text-rose-700', 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v6M12 16h.01'],
    ];
    $columns = ['name' => 'Announcement', 'type' => 'Type', 'audience' => 'Audience', 'schedule' => 'Schedule', 'status' => 'Status'];
    $audiences = ['everyone' => 'Everyone', 'visitors' => 'Visitors', 'members' => 'Members', 'admins' => 'Admins'];
    $calendar = 'M8 3v4M16 3v4M4 10h16M6 5h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V7a2 2 0 012-2z';
    $megaphone = $cards[0][3];
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold text-gray-900 dark:text-white">Announcements</h2>
            <p class="text-sm text-gray-500 mt-1">Create and schedule messages that appear at the top of the newsfeed.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ url('/admin/announcements/settings') }}" class="inline-flex items-center rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">Settings</a>
            <a href="{{ url('/admin/announcements/create') }}" class="inline-flex items-center gap-2 rounded-lg bg-gray-900 dark:bg-white px-4 py-2 text-sm font-semibold text-white dark:text-gray-900 hover:opacity-90"><span aria-hidden="true">+</span> Add Announcement</a>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach($cards as [$label, $value, $color, $path])
        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 sm:p-5">
            <svg class="w-5 h-5 {{ $color }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}"/></svg>
            <p class="mt-4 text-sm text-gray-500">{{ $label }}</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($value) }}</p>
        </div>
        @endforeach
    </div>

    <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden">
        @if($stats['total'] === 0)
            <div class="px-6 py-14 text-center">
                <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700 text-gray-500">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $megaphone }}"/></svg>
                </span>
                <p class="mt-4 font-semibold text-gray-900 dark:text-white">No announcements yet</p>
                <p class="mt-1 text-sm text-gray-500 max-w-sm mx-auto">Create an announcement to share an important message on the newsfeed.</p>
                <a href="{{ url('/admin/announcements/create') }}" class="mt-4 inline-flex items-center gap-2 rounded-lg bg-gray-900 dark:bg-white px-4 py-2 text-sm font-semibold text-white dark:text-gray-900 hover:opacity-90"><span aria-hidden="true">+</span> Add Announcement</a>
            </div>
        @else
            <form method="GET" action="{{ url('/admin/announcements') }}" class="flex flex-wrap items-center justify-between gap-3 p-4">
                @if($sort)<input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="dir" value="{{ $dir }}">@endif
                <label class="relative block w-full sm:w-48">
                    <span class="sr-only">Search announcements</span>
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M11 18a7 7 0 100-14 7 7 0 000 14zM20 20l-4-4"/></svg>
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search" class="w-full rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 py-1.5 pl-9 pr-3 text-sm text-gray-900 dark:text-white">
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">Show
                    <select name="per_page" onchange="this.form.submit()" class="rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 py-1.5 pl-3 pr-8 text-sm">
                        @foreach([10, 25, 50] as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>@endforeach
                    </select>
                </label>
            </form>
            <div class="relative overflow-x-auto border-t border-gray-100 dark:border-gray-700">
                <table class="w-full text-sm text-gray-700 dark:text-gray-300">
                    <thead class="text-left text-gray-500">
                        <tr>
                            @foreach($columns as $key => $text)
                            <th class="px-4 py-3 whitespace-nowrap" @if($sort === $key) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a href="{{ request()->fullUrlWithQuery(['sort' => $key, 'dir' => $sort === $key && $dir === 'asc' ? 'desc' : 'asc', 'page' => null]) }}" class="inline-flex items-center gap-1 hover:text-gray-900 dark:hover:text-white">{{ $text }} <span aria-hidden="true" class="{{ $sort === $key ? '' : 'opacity-40' }}">{{ $sort === $key ? ($dir === 'asc' ? '↑' : '↓') : '↕' }}</span></a>
                            </th>
                            @endforeach
                            <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($items as $a)
                        @php [$iconColor, $typePill, $typePath] = $types[$a->type] ?? $types['info']; [$statusPill, $statusPath] = $status[$a->status()]; @endphp
                        <tr class="border-t border-gray-100 dark:border-gray-700">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3 min-w-[12rem]">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700 {{ $iconColor }}">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $typePath }}"/></svg>
                                    </span>
                                    <span class="min-w-0">
                                        <a class="block font-semibold text-gray-900 dark:text-white hover:underline" href="{{ url('/admin/announcements/'.$a->id.'/edit') }}">{{ $a->name }}</a>
                                        <span class="block text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($a->messageText(), 60) }}</span>
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $typePill }}">{{ ucfirst($a->type) }}</span></td>
                            <td class="px-4 py-3"><span class="rounded-full bg-gray-100 dark:bg-gray-700 px-2 py-0.5 text-xs font-medium">{{ $audiences[$a->audience] ?? $a->audience }}</span></td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @foreach([[$a->starts_at, ''], [$a->ends_at, 'text-gray-500']] as [$when, $tone])
                                <span class="flex items-center gap-2 {{ $tone }}">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="{{ $calendar }}"/></svg>
                                    <span class="sr-only">{{ $loop->first ? 'Starts' : 'Ends' }}</span>{{ $when->format('d M Y, H:i') }}
                                </span>
                                @endforeach
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $statusPill }}">
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $statusPath }}"/></svg>
                                    {{ ucfirst($a->status()) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right" x-data="{ open: false, top: 0, left: 0 }">
                                {{-- Fixed position so the scrolling table cannot cut the menu off. --}}
                                <button type="button" aria-label="Actions for {{ $a->name }}" :aria-expanded="open"
                                        @click="const r = $el.getBoundingClientRect(); top = r.bottom + 4; left = r.right - 140; open = !open"
                                        class="h-8 w-8 rounded-lg text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">⋮</button>
                                <div x-show="open" x-cloak @click.outside="open = false" @keydown.escape.window="open = false" @scroll.window.capture="open = false"
                                     :style="`position:fixed; top:${top}px; left:${left}px; width:140px; z-index:40`"
                                     class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-1 text-left shadow-lg">
                                    <a href="{{ url('/admin/announcements/'.$a->id.'/edit') }}" class="block rounded-md px-3 py-1.5 hover:bg-gray-100 dark:hover:bg-gray-700">Edit</a>
                                    <form method="POST" action="{{ url('/admin/announcements/'.$a->id) }}" onsubmit="return confirm('Delete this announcement?')">
                                        @csrf @method('DELETE')
                                        <button class="block w-full rounded-md px-3 py-1.5 text-left text-rose-600 hover:bg-rose-50 dark:hover:bg-gray-700">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nothing matches “{{ $search }}”.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-100 dark:border-gray-700 px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                Displaying ({{ $items->firstItem() ?? 0 }}-{{ $items->lastItem() ?? 0 }} of {{ $items->total() }})
            </div>
        @endif
    </div>
    {{ $items->links() }}
</div>
@endsection
