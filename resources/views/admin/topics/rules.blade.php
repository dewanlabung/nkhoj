@extends('layouts.admin')
@section('title', 'Topic Rules')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Topics — Rules</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Organize posts into topics and decide where a topic is required.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<div class="{{ $card }} p-5 mb-4">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Add Rules</h2>
    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">A post with no topic that contains one of these words or hashtags is filed under the topic you choose. Hashtags are checked first, then words in the order they were added.</p>
    <form method="POST" action="/admin/topics/rules" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        @csrf
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Rule Type</label>
            <select name="type" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                <option value="word">Word or Phrase</option>
                <option value="hashtag">Hashtag</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Word or Hashtag</label>
            <input type="text" name="value" required placeholder="startup, funding, pitch" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
            <p class="text-xs text-gray-400 mt-1">Separate several with commas.</p>
        </div>
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Topic</label>
            <select name="category_id" required class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                <option value="">Choose a Topic</option>
                @foreach($topics as $t)
                <option value="{{ $t->id }}">{{ $t->parent_id ? '— ' : '' }}{{ $t->name_en }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4 text-right">
            <button class="px-5 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">Add Rules</button>
        </div>
    </form>
</div>

<div class="{{ $card }} p-4 mb-4 text-sm text-gray-600 dark:text-gray-300">
    <strong>Old Posts.</strong> Rules only file new posts. To file the posts you already have, turn on <em>File Old Posts</em> in <a href="/admin/topics/settings" class="text-brand-600 hover:underline">Settings</a>.
</div>

<form method="POST" action="/admin/topics/rules/bulk" onsubmit="return confirm('Delete the ticked rules?')">
    @csrf
    <div class="flex items-center gap-2 mb-2">
        <select name="action" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
            <option value="delete">Delete</option>
        </select>
        <button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Apply</button>
        <div class="ml-auto flex gap-2">
            <input form="rule-search-form" name="search" value="{{ request('search') }}" placeholder="Search" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
        </div>
    </div>
    <div class="{{ $card }} overflow-x-auto">
        <table class="w-full text-sm text-gray-700 dark:text-gray-200">
            <thead class="text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="p-3"><input type="checkbox" onclick="this.closest('table').querySelectorAll('tbody input').forEach(c => c.checked = this.checked)"></th>
                    <th class="p-3">Word or Hashtag</th>
                    <th class="p-3">Type</th>
                    <th class="p-3">Topic</th>
                    <th class="p-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($rules as $rule)
            <tr>
                <td class="p-3"><input type="checkbox" name="ids[]" value="{{ $rule->id }}"></td>
                <td class="p-3 font-semibold">{{ $rule->type === 'hashtag' ? '#' . $rule->value : $rule->value }}</td>
                <td class="p-3"><span class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-xs">{{ $rule->type === 'hashtag' ? 'Hashtag' : 'Word or Phrase' }}</span></td>
                <td class="p-3">{{ $rule->topic?->name_en ?? '—' }}</td>
                <td class="p-3 text-right">
                    <button form="delete-rule-{{ $rule->id }}" class="text-red-400 hover:text-red-600 text-xs font-semibold">Delete</button>
                </td>
            </tr>
            @empty
            <tr><td colspan="5" class="p-6 text-center text-gray-400">No rules yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</form>

{{-- Kept outside the bulk form: a form inside another form is dropped by the browser, and its fields end up in the outer one. --}}
<form id="rule-search-form" method="GET" class="hidden"></form>
@foreach($rules as $rule)
<form id="delete-rule-{{ $rule->id }}" method="POST" action="/admin/topics/rules/{{ $rule->id }}" class="hidden">@csrf @method('DELETE')</form>
@endforeach

<div class="mt-4">{{ $rules->links() }}</div>
@endsection
