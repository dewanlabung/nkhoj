@extends('layouts.admin')
@section('title', 'Advanced Samaj settings')
@section('content')
@php $in = 'rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-sm px-3 py-2'; @endphp
<a href="/admin/samaj" class="text-sm text-indigo-600 font-semibold">← Samaj</a>
<h1 class="text-xl font-bold text-gray-900 dark:text-white mt-2">Advanced Samaj settings</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mt-1 max-w-xl">
    Defaults for every newly created Samaj. A Samaj's own admin can still turn any module on or off,
    and change its post limit, for that Samaj alone in its own Settings page — these only decide what
    a brand-new Samaj starts with.
</p>

@if(session('success'))
<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm my-3">{{ session('success') }}</p>
@endif
@if($errors->any())<p role="alert" class="bg-red-50 text-red-700 rounded-lg px-4 py-3 text-sm my-3">{{ $errors->first() }}</p>@endif

<form method="POST" action="/admin/samaj/settings" class="max-w-xl mt-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-3 text-sm text-gray-700 dark:text-gray-200">
    @csrf @method('PUT')

    <h2 class="font-bold text-gray-900 dark:text-white">Modules enabled by default</h2>
    @foreach(['default_module_qna' => 'Q&A', 'default_module_articles' => 'Articles', 'default_module_timeline' => 'Timeline', 'default_module_proposals' => 'Proposals', 'default_module_events' => 'Events', 'default_module_aid' => 'Mutual aid board', 'default_module_resources' => 'Local resources directory', 'default_module_chapters' => 'Regional chapters'] as $key => $label)
    <label class="flex items-center gap-2"><input type="checkbox" name="{{ $key }}" value="1" @checked($defaults[$key])> {{ $label }}</label>
    @endforeach

    <h2 class="font-bold pt-2 text-gray-900 dark:text-white">Posting</h2>
    <label class="block">
        Member post limit (per day)
        <input type="number" name="default_member_post_limit_per_day" min="0" max="1000" value="{{ $defaults['default_member_post_limit_per_day'] }}" class="{{ $in }} w-24">
    </label>
    <p class="text-xs text-gray-400">How many posts an ordinary member can make a day in a new Samaj. Admins and moderators are never limited. 0 = unlimited.</p>

    <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white font-semibold">Save</button>
</form>
@endsection
