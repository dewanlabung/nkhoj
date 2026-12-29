@extends('layouts.app')
@section('title', $poll->question)

@section('content')
<div class="space-y-3">
    <p class="text-sm"><a href="/polls" class="text-brand-600 font-semibold">← All polls</a></p>
    @include('partials.poll-card', ['poll' => $poll])
    <p class="text-xs text-gray-400">@if($poll->topic){{ $poll->topic->icon }} {{ $poll->topic->name_en }} · @endif by {{ $poll->author?->name }} · {{ $poll->created_at?->diffForHumans() }}</p>
</div>
@endsection
