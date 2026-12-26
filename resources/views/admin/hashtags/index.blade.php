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
@if($top->isNotEmpty())
<div class="{{ $card }} p-4 mb-4">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Most followed</h2>
    @foreach($top as $tag)
    <div class="mb-2 text-sm text-gray-700 dark:text-gray-200">
        <div class="flex justify-between"><span>#{{ $tag->name }}</span><span class="text-xs text-gray-400">{{ $tag->followers_total }}</span></div>
        <div class="h-1.5 rounded-full bg-gray-100 dark:bg-gray-700"><div class="h-full rounded-full bg-indigo-500" style="width:{{ (int) (100 * $tag->followers_total / $top->max('followers_total')) }}%"></div></div>
    </div>
    @endforeach
</div>
@endif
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
            <thead class="text-left text-xs uppercase text-gray-500"><tr><th class="p-3"><input type="checkbox" aria-label="Tick all" onclick="this.closest('table').querySelectorAll('tbody input').forEach(c => c.checked = this.checked)"></th><th class="p-3">Hashtag</th><th class="p-3">Followers</th><th class="p-3">Posts</th><th class="p-3">This week</th><th class="p-3">Status</th></tr></thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($tags as $tag)
            <tr><td class="p-3"><input type="checkbox" name="ids[]" value="{{ $tag->id }}" aria-label="{{ $tag->name }}"></td>
                <td class="p-3"><a href="/hashtags/{{ $tag->slug }}" class="font-semibold">#{{ $tag->name }}</a></td>
                <td class="p-3">{{ $tag->followers_total }}</td><td class="p-3">{{ $tag->posts_total }}</td><td class="p-3">{{ $tag->week_total }}</td>
                <td class="p-3 text-xs">{{ collect([$tag->is_featured ? 'Featured' : null, $tag->auto_follow ? 'Auto follow' : null, $tag->is_blocked ? 'Blocked' : null])->filter()->join(', ') }}</td></tr>
            @empty
            <tr><td colspan="6" class="p-8 text-center text-gray-400">No hashtags.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</form>
<div class="mt-4">{{ $tags->links() }}</div>
@endsection
