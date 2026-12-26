@extends('layouts.admin')
@section('title', 'Hashtag settings')
@section('content')
@php $in = 'rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-sm px-3 py-2'; @endphp
<a href="/admin/hashtags" class="text-sm text-indigo-600 font-semibold">← Hashtags</a>
@if($errors->any())<p role="alert" class="bg-red-50 text-red-700 rounded-lg px-4 py-3 text-sm my-3">{{ $errors->first() }}</p>@endif
<form method="POST" action="/admin/hashtags/settings" class="max-w-xl mt-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-3 text-sm text-gray-700 dark:text-gray-200">
    @csrf @method('PUT')
    <label class="block">Hashtags a member can follow <input type="number" name="limit" min="1" max="500" value="{{ $s['limit'] }}" class="{{ $in }} w-24"></label>
    @foreach(['replace_tag_page' => 'Hashtag links open the new hashtag page instead of the old tag page', 'card' => 'Show a card when a mouse rests on a hashtag link'] as $key => $label)
    <label class="flex items-center gap-2"><input type="checkbox" name="{{ $key }}" value="1" @checked($s[$key])> {{ $label }}</label>
    @endforeach
    <h2 class="font-bold pt-2 text-gray-900 dark:text-white">Discover tab lists</h2>
    @foreach(['featured' => 'Featured', 'trending' => 'Trending this week', 'followed' => 'Most followed', 'yours' => 'From the member’s own posts'] as $key => $label)
    <label class="flex items-center gap-2"><input type="checkbox" name="discover[]" value="{{ $key }}" @checked(in_array($key, $s['discover']))> {{ $label }}</label>
    @endforeach
    <label class="block">Welcome picker for <select name="welcome" class="{{ $in }}">@foreach(['new' => 'New members', 'all' => 'Everyone, once', 'off' => 'Nobody'] as $key => $label)<option value="{{ $key }}" @selected($s['welcome'] === $key)>{{ $label }}</option>@endforeach</select></label>
    <h2 class="font-bold pt-2 text-gray-900 dark:text-white">Summaries</h2>
    @foreach(['summary' => 'Send summaries', 'daily' => 'Members can choose daily', 'weekly' => 'Members can choose weekly', 'email' => 'Members can also have it by email'] as $key => $label)
    <label class="flex items-center gap-2"><input type="checkbox" name="{{ $key }}" value="1" @checked($s[$key])> {{ $label }}</label>
    @endforeach
    <label class="block">Default for members <select name="default" class="{{ $in }}">@foreach(['weekly' => 'Weekly', 'daily' => 'Daily', 'off' => 'Off'] as $key => $label)<option value="{{ $key }}" @selected($s['default'] === $key)>{{ $label }}</option>@endforeach</select></label>
    <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white font-semibold">Save</button>
</form>
@endsection
