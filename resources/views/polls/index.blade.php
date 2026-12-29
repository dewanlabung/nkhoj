@extends('layouts.app')
@section('title', 'Polls')
@section('shell', 'off')

@section('content')
<div class="px-4 py-6 space-y-4">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Polls</h1>
    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4 items-start">
        @forelse($polls as $poll)
            @include('partials.poll-card', ['poll' => $poll])
        @empty
            <p class="text-gray-400 text-sm">No polls yet.</p>
        @endforelse
    </div>
    <div>{{ $polls->links() }}</div>
</div>
@endsection
