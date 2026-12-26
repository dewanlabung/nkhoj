@extends('layouts.admin')
@section('title', 'AI Spam Guard — Training')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Training</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Every Spam or Not Spam decision your team makes becomes an example the AI is shown with future checks.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Spam Examples</p>
        <p class="text-2xl font-bold text-red-500">{{ $counts['spam'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Not Spam Examples</p>
        <p class="text-2xl font-bold text-green-500">{{ $counts['not_spam'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Known Spam Repeats</p>
        <p class="text-2xl font-bold text-gray-700 dark:text-gray-200">{{ $counts['known_repeats'] }}</p>
    </div>
</div>

@if($counts['spam'] + $counts['not_spam'] < 10)
<div class="bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 rounded-xl px-4 py-3 text-sm mb-5">
    The AI has few examples of real content to compare with. When it flags something that is fine, mark it Not Spam in Checks so it learns what your members normally post.
</div>
@endif

<div class="flex gap-1 mb-4 text-sm font-medium">
    <a href="?filter=all" class="px-3 py-1.5 rounded-full {{ $filter === 'all' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">All</a>
    <a href="?filter=spam" class="px-3 py-1.5 rounded-full {{ $filter === 'spam' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Spam</a>
    <a href="?filter=not_spam" class="px-3 py-1.5 rounded-full {{ $filter === 'not_spam' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Not Spam</a>
</div>

<div class="{{ $card }} overflow-x-auto">
    <table class="w-full text-sm text-gray-700 dark:text-gray-200">
        <thead class="text-left text-xs uppercase text-gray-500">
            <tr>
                <th class="p-3">Example</th>
                <th class="p-3">Author</th>
                <th class="p-3">Decision</th>
                <th class="p-3">Marked</th>
                <th class="p-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($examples as $example)
        <tr>
            <td class="p-3 max-w-md">
                <span class="text-xs font-semibold text-gray-400 block mb-0.5">{{ $example->contentTypeLabel() }}</span>
                <span class="line-clamp-2">{{ $example->content_snippet }}</span>
            </td>
            <td class="p-3">{{ $example->author->name ?? '—' }}</td>
            <td class="p-3">
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $example->decision === 'spam' ? 'bg-red-50 dark:bg-red-900/20 text-red-600' : 'bg-green-50 dark:bg-green-900/20 text-green-600' }}">
                    {{ $example->decision === 'spam' ? 'Spam' : 'Not Spam' }}
                </span>
                <span class="text-xs text-gray-400 block">{{ $example->decidedBy->name ?? 'System' }}</span>
            </td>
            <td class="p-3 text-xs text-gray-400">{{ $example->decided_at?->format('j M Y') }}</td>
            <td class="p-3 text-right">
                <form method="POST" action="/admin/spam-guard/training/{{ $example->id }}" onsubmit="return confirm('Remove this example?')">
                    @csrf @method('DELETE')
                    <button class="text-gray-400 hover:text-red-500">&times;</button>
                </form>
            </td>
        </tr>
        @empty
        <tr><td colspan="5" class="p-6 text-center text-gray-400">No examples yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $examples->links() }}</div>
@endsection
