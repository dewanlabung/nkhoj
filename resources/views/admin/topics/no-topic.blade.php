@extends('layouts.admin')
@section('title', 'No Topic')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Topics — No Topic</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Organize posts into topics and decide where a topic is required.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<div class="bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-400 rounded-lg px-4 py-3 text-sm mb-4">
    Posts without a topic: published before Topics was installed, sent from older mobile apps, or made optional by Settings. Select some and move them to a topic.
</div>

<form method="POST" action="/admin/topics/no-topic/move">
    @csrf
    <div class="flex items-center gap-2 mb-3">
        <select name="category_id" required class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
            <option value="">Move to Topic</option>
            @foreach($topics as $t)
            <option value="{{ $t->id }}">{{ $t->parent_id ? '— ' : '' }}{{ $t->name_en }}</option>
            @endforeach
        </select>
        <button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Apply</button>
        <span class="ml-auto text-sm text-gray-400">Show {{ $posts->perPage() }}</span>
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <table class="w-full text-sm text-gray-700 dark:text-gray-200">
            <thead class="text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="p-3"><input type="checkbox" aria-label="Tick all" onclick="this.closest('table').querySelectorAll('tbody input').forEach(c => c.checked = this.checked)"></th>
                    <th class="p-3">Post</th>
                    <th class="p-3">Author</th>
                    <th class="p-3">Type</th>
                    <th class="p-3">Date</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($posts as $post)
            <tr>
                <td class="p-3"><input type="checkbox" name="ids[]" value="{{ $post->id }}"></td>
                <td class="p-3">
                    <a href="/posts/{{ $post->slug }}" target="_blank" class="font-semibold hover:text-brand-600">#{{ $post->id }}</a>
                    <span class="text-gray-400">{{ \Illuminate\Support\Str::limit($post->title, 70) }}</span>
                </td>
                <td class="p-3">{{ $post->author->name ?? '—' }}</td>
                <td class="p-3"><span class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-xs">{{ ucfirst(str_replace('_', ' ', $post->post_format ?? 'article')) }}</span></td>
                <td class="p-3 text-gray-400">{{ $post->created_at->diffForHumans() }}</td>
            </tr>
            @empty
            <tr><td colspan="5" class="p-6 text-center text-gray-400">Every post has a topic.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</form>

<div class="mt-4">{{ $posts->links() }}</div>
@endsection
