{{-- Latest open poll, unless a poll widget already shows it in the sidebar --}}
@php
$_poll = $sidebarWidgets->contains('type', 'voting_poll') ? null
    : \Illuminate\Support\Facades\Cache::remember('widget_voting_poll', 300, fn() =>
        \App\Models\MediaContent\Poll::with('options')->where('audience', 'public')->latest()->first()
    );
@endphp
@if($_poll && (!$_poll->expires_at || $_poll->expires_at->isFuture()))
    @include('partials._widget', [
        'widget' => new \App\Models\Core\Widget(['type' => 'voting_poll', 'title' => 'Poll', 'config' => []]),
        'data'   => ['voting_poll' => $_poll],
    ])
@endif
