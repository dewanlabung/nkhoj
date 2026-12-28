@extends('layouts.admin')
@section('title', 'Stories')

@section('content')
<div class="space-y-5">

    {{-- Counts --}}
    <div class="grid grid-cols-3 gap-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
            <p class="text-xs text-gray-400">Total</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $counts['total'] }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
            <p class="text-xs text-gray-400">Active (not yet expired)</p>
            <p class="text-2xl font-bold text-green-600">{{ $counts['active'] }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
            <p class="text-xs text-gray-400">Expired (awaiting purge)</p>
            <p class="text-2xl font-bold text-gray-400">{{ $counts['expired'] }}</p>
        </div>
    </div>

    <p class="text-xs text-gray-400">
        Expired stories are cleared out by the hourly <code class="bg-gray-100 dark:bg-gray-700 px-1 rounded">stories:purge-expired</code> job,
        which also deletes the media file — except stories saved into a user's Highlights, which are kept on purpose.
    </p>

    {{-- Filters + per-page --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-50 dark:border-gray-700 flex items-center justify-between flex-wrap gap-2">
            <form method="GET" class="flex items-center gap-2 flex-wrap">
                <select name="status" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 focus:outline-none">
                    <option value="">All statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>Expired</option>
                </select>
                <select name="media_type" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 focus:outline-none">
                    <option value="">All media types</option>
                    <option value="image" {{ request('media_type') === 'image' ? 'selected' : '' }}>Image</option>
                    <option value="video" {{ request('media_type') === 'video' ? 'selected' : '' }}>Video</option>
                </select>
                <input type="hidden" name="per_page" value="{{ request('per_page', 20) }}">
            </form>
            <form method="GET" class="flex items-center gap-2">
                <input type="hidden" name="status" value="{{ request('status') }}">
                <input type="hidden" name="media_type" value="{{ request('media_type') }}">
                <select name="per_page" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 focus:outline-none">
                    @foreach([10,20,50,100] as $pp)
                    <option value="{{ $pp }}" {{ request('per_page', 20) == $pp ? 'selected' : '' }}>{{ $pp }} / page</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-50 dark:border-gray-700 text-left text-xs text-gray-400">
                        <th class="px-5 py-3 font-medium">Preview</th>
                        <th class="px-5 py-3 font-medium">User</th>
                        <th class="px-5 py-3 font-medium">Type</th>
                        <th class="px-5 py-3 font-medium">Caption</th>
                        <th class="px-5 py-3 font-medium">Status</th>
                        <th class="px-5 py-3 font-medium">Reactions</th>
                        <th class="px-5 py-3 font-medium">Highlighted?</th>
                        <th class="px-5 py-3 font-medium">Posted</th>
                        <th class="px-5 py-3 font-medium text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                    @forelse($stories as $story)
                    <tr>
                        <td class="px-5 py-3">
                            @if($story->media_type === 'image' && $story->media_url)
                            <img src="{{ $story->media_url }}" class="w-10 h-10 rounded-lg object-cover bg-gray-100 dark:bg-gray-700" alt="">
                            @else
                            <div class="w-10 h-10 rounded-lg bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-gray-400">
                                {{ $story->media_type === 'video' ? '🎥' : '📝' }}
                            </div>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $story->user?->name ?? '—' }}</td>
                        <td class="px-5 py-3 text-gray-500 capitalize">{{ $story->media_type }}</td>
                        <td class="px-5 py-3 text-gray-500 max-w-[220px] truncate">
                            {{ $story->caption ?: '—' }}
                            @if($story->post)
                            <a href="/posts/{{ $story->post->slug }}" target="_blank" class="text-brand-600 hover:underline text-xs block">→ from post</a>
                            @endif
                        </td>
                        <td class="px-5 py-3">
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $story->isExpired() ? 'bg-gray-100 text-gray-500 dark:bg-gray-700' : 'bg-green-50 text-green-600 dark:bg-green-900/30' }}">
                                {{ $story->isExpired() ? 'Expired' : 'Active' }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-gray-500">{{ $story->reactions_count }}</td>
                        <td class="px-5 py-3">
                            @if($story->highlights->isNotEmpty())
                            <span class="text-xs text-brand-600">★ {{ $story->highlights->pluck('title')->implode(', ') }}</span>
                            @else
                            <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-gray-400 text-xs whitespace-nowrap">{{ $story->created_at->diffForHumans() }}</td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <a href="/stories/{{ $story->id }}" target="_blank" class="text-xs text-gray-400 hover:text-brand-600 mr-3">View</a>
                            <form method="POST" action="/admin/stories/{{ $story->id }}" onsubmit="return confirm('Delete this story and its media file?')" class="inline">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="px-5 py-16 text-center text-gray-400">
                            <p class="text-4xl mb-3">📷</p>
                            <p>No stories match these filters.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $stories->links() }}</div>
    </div>
</div>
@endsection
