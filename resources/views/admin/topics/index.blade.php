@extends('layouts.admin')
@section('title', 'Topics')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<div class="flex items-center justify-between mb-1">
    <div>
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">Topics</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">Organize posts into topics and decide where a topic is required.</p>
    </div>
    <a href="/admin/topics/create" class="px-4 py-2 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold">+ Add New Topic</a>
</div>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm my-4">{{ session('success') }}</p>@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 my-4">
    @foreach($stats as $label => $value)
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</p>
        <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($value) }}</p>
    </div>
    @endforeach
</div>

<form method="GET" class="flex items-center gap-2 mb-3">
    <input type="text" name="search" value="{{ $q }}" placeholder="Search"
        class="rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white w-64">
    <button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Search</button>
    <select name="show" onchange="this.form.submit()" class="ml-auto rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
        @foreach([10, 25, 50] as $n)<option value="{{ $n }}" @selected($perPage === $n)>Show {{ $n }}</option>@endforeach
    </select>
</form>

<div class="{{ $card }} overflow-x-auto">
    <table class="w-full text-sm text-gray-700 dark:text-gray-200">
        <thead class="text-left text-xs uppercase text-gray-500">
            <tr>
                <th class="p-3">Topic</th>
                <th class="p-3">Parent</th>
                <th class="p-3">Posts</th>
                <th class="p-3">Followers</th>
                <th class="p-3">Who Can Post</th>
                <th class="p-3">Order</th>
                <th class="p-3">Status</th>
                <th class="p-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($topics as $topic)
            @include('admin.topics._row', ['topic' => $topic, 'parentName' => '—', 'indent' => false])
            @foreach($topic->children as $child)
                @include('admin.topics._row', ['topic' => $child, 'parentName' => $topic->displayName(), 'indent' => true])
            @endforeach
        @empty
            <tr><td colspan="8" class="p-6 text-center text-gray-400">No topics yet. Click "+ Add New Topic" to create one.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $topics->links() }}</div>
@endsection
