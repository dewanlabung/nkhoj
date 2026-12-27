@extends('layouts.admin')
@section('title', 'Hashtags')
@section('content')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp
<div class="flex flex-wrap gap-3 mb-4 text-sm font-semibold">
    @foreach(['' => 'All', 'featured' => 'Featured', 'auto' => 'Auto follow', 'blocked' => 'Blocked'] as $key => $label)
    <a href="/admin/hashtags{{ $key ? '?filter=' . $key : '' }}" class="{{ (string) $filter === $key ? 'text-indigo-600' : 'text-gray-500' }}">{{ $label }}</a>
    @endforeach
    <span class="ml-auto flex gap-3">
        <a href="/hashtags" class="text-gray-500" target="_blank">Hashtags page ↗</a>
        @if(auth()->user()->role === 'admin')<a href="/admin/hashtags/settings" class="text-indigo-600">Settings</a>@endif
    </span>
</div>
@if($errors->any())<p role="alert" class="bg-red-50 text-red-700 rounded-lg px-4 py-3 text-sm mb-4">{{ $errors->first() }}</p>@endif
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    @foreach($stats as $label => $value)<div class="{{ $card }} p-4"><p class="text-xs text-gray-500">{{ $label }}</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $value }}</p></div>@endforeach
</div>
<details class="{{ $card }} p-4 mb-4 text-sm text-gray-600 dark:text-gray-300">
    <summary class="font-bold text-gray-900 dark:text-white cursor-pointer">How it works</summary>
    <ul class="list-disc pl-5 mt-2 space-y-1">
        <li>Every post tag is a hashtag. #words written in a member’s post are added to its tags.</li>
        <li><strong>Featured</strong> hashtags lead the Discover tab and the welcome picker. 8 to 12 is a good number.</li>
        <li><strong>Auto follow</strong> gives new members those hashtags from their first day.</li>
        <li><strong>Blocked</strong> hashtags cannot be followed and leave Discover. Their posts stay.</li>
        <li>Summaries are sent hourly by the scheduler, so your host needs the Laravel cron job.</li>
    </ul>
</details>
<div class="mb-4">@include('admin.partials.tag-trends', ['base' => '/admin/hashtags'])</div>
<div x-data="{ edit: null }">
<div class="flex flex-wrap gap-2 mb-3">
    <form method="POST" action="/admin/hashtags" class="flex gap-2">@csrf<input name="name" required maxlength="50" placeholder="New hashtag" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white"><button class="px-4 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Add</button></form>
    <form method="GET" class="ml-auto flex gap-2">@if($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif<input name="q" value="{{ $q }}" placeholder="Search" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white"></form>
</div>
<form method="POST" action="/admin/hashtags/bulk" onsubmit="return this.action.value !== 'delete' || confirm('Delete these hashtags? They are also removed from posts and questions.')">
    @csrf
    <div class="flex gap-2 mb-2">
        <select name="action" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
            @foreach(['feature' => 'Feature', 'unfeature' => 'Remove feature', 'auto' => 'Auto follow on', 'unauto' => 'Auto follow off', 'block' => 'Block', 'unblock' => 'Unblock', 'delete' => 'Delete'] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        <button class="px-4 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Apply to ticked</button>
    </div>
    <div class="{{ $card }} overflow-x-auto">
        <table class="w-full text-sm text-gray-700 dark:text-gray-200">
            <thead class="text-left text-xs uppercase text-gray-500"><tr><th class="p-3"><input type="checkbox" aria-label="Tick all" onclick="this.closest('table').querySelectorAll('tbody input').forEach(c => c.checked = this.checked)"></th><th class="p-3">Hashtag</th><th class="p-3 hidden md:table-cell">Followers</th><th class="p-3 hidden md:table-cell">Posts</th><th class="p-3 hidden 2xl:table-cell">This week</th><th class="p-3 hidden 2xl:table-cell">Status</th><th class="p-3 text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($tags as $tag)
            <tr><td class="p-3"><input type="checkbox" name="ids[]" value="{{ $tag->id }}" aria-label="{{ $tag->name }}"></td>
                <td class="p-3 break-all"><a href="/hashtags/{{ $tag->slug }}" class="font-semibold">#{{ $tag->name }}</a>
                    <span class="block 2xl:hidden text-xs text-gray-400 break-normal">{{ collect([$tag->followers_total . ' followers', $tag->posts_total . ' posts', $tag->is_featured ? 'Featured' : null, $tag->auto_follow ? 'Auto follow' : null, $tag->is_blocked ? 'Blocked' : null])->filter()->join(' · ') }}</span></td>
                <td class="p-3 hidden md:table-cell">{{ $tag->followers_total }}</td><td class="p-3 hidden md:table-cell">{{ $tag->posts_total }}</td><td class="p-3 hidden 2xl:table-cell">{{ $tag->week_total }}</td>
                <td class="p-3 text-xs hidden 2xl:table-cell">{{ collect([$tag->is_featured ? 'Featured' : null, $tag->auto_follow ? 'Auto follow' : null, $tag->is_blocked ? 'Blocked' : null])->filter()->join(', ') }}</td>
                <td class="p-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:flex xl:justify-end gap-1 whitespace-nowrap text-xs font-semibold">
                        <button type="button" class="px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600" @click="edit = {{ \Illuminate\Support\Js::from(['id' => $tag->id, 'name_en' => $tag->name_en, 'name_ne' => $tag->name_ne ?? '']) }}">Edit</button>
                        <button form="row-{{ $tag->id }}" name="action" value="{{ $tag->is_featured ? 'unfeature' : 'feature' }}" class="px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600">{{ $tag->is_featured ? 'Unfeature' : 'Feature' }}</button>
                        <button form="row-{{ $tag->id }}" name="action" value="{{ $tag->is_blocked ? 'unblock' : 'block' }}" class="px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600">{{ $tag->is_blocked ? 'Unblock' : 'Block' }}</button>
                        <button form="row-{{ $tag->id }}" name="action" value="delete" data-confirm="Delete #{{ $tag->name }}? It is also removed from {{ $tag->posts_total }} published items." onclick="return confirm(this.dataset.confirm)" class="px-3 py-1.5 rounded-lg border border-red-200 dark:border-red-800 text-red-600">Delete</button>
                    </div>
                </td></tr>
            @empty
            <tr><td colspan="7" class="p-8 text-center text-gray-400">No hashtags.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</form>
{{-- The row buttons submit these, since a form cannot sit inside the bulk form. --}}
@foreach($tags as $tag)
<form id="row-{{ $tag->id }}" method="POST" action="/admin/hashtags/bulk" class="hidden">@csrf<input type="hidden" name="ids[]" value="{{ $tag->id }}"></form>
@endforeach
<div class="mt-4">{{ $tags->withQueryString()->links() }}</div>
@include('admin.partials.tag-edit', ['action' => '/admin/hashtags'])
</div>
@endsection
