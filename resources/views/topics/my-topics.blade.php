@extends('layouts.app')
@section('shell', 'left')
@section('title', 'My Topics')
@section('description', 'One feed of every topic you follow.')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">My Topics</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400">One feed of every topic you follow.</p>
</div>

<div class="flex items-center gap-6 border-b border-gray-200 dark:border-gray-700 mb-5 text-sm font-semibold">
    <a href="/topics" class="pb-2 -mb-px text-gray-500">All Topics</a>
    <a href="/topics?tab=following" class="pb-2 -mb-px text-gray-500">Following <span class="ml-1 text-xs bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 rounded-full">{{ $followed->count() }}</span></a>
    <a href="/my-topics" class="pb-2 -mb-px border-b-2 border-brand-500 text-brand-600">My Topics Feed</a>
</div>

@if($followed->isNotEmpty())
<div class="flex flex-wrap gap-2 mb-5">
    @foreach($followed as $topic)
    <a href="/topics/{{ $topic->slug }}" class="text-xs font-semibold px-3 py-1.5 rounded-full"
        style="background: {{ $topic->color ?? '#6366f1' }}1a; color: {{ $topic->color ?? '#6366f1' }}">{{ $topic->icon }} {{ $topic->displayName() }}</a>
    @endforeach
</div>
@endif

<h2 class="font-bold text-gray-900 dark:text-white text-sm mb-3">Latest Posts</h2>

@if($followed->isEmpty())
<div class="text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
    <p class="text-gray-400 mb-3">You aren't following any topics yet.</p>
    <a href="/topics" class="inline-block px-4 py-2 bg-brand-500 text-white text-sm font-semibold rounded-xl hover:bg-brand-600 transition-colors">Browse Topics</a>
</div>
@else
    @include('partials.posts-feed', ['posts' => $posts])
@endif
@endsection
