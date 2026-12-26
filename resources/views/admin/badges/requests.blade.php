@extends('layouts.admin')
@section('title', 'Badge requests')
@section('content')
@include('admin.badges._tabs')
<div class="flex gap-3 mb-3 text-sm">@foreach(['pending', 'approved', 'rejected'] as $s)<a href="?status={{ $s }}" class="{{ $status === $s ? 'font-bold text-indigo-600' : 'text-gray-500' }}">{{ ucfirst($s) }}</a>@endforeach</div>
<div class="space-y-3 max-w-3xl">
    @forelse($requests as $item)
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 space-y-2 text-sm text-gray-700 dark:text-gray-200">
        <div class="flex items-center gap-3"><x-badge-icon :badge="$item->badge" :size="30" /><p><strong>{{ $item->user->name }}</strong> ({{ $item->user->username }}) asks for <strong>{{ $item->badge->name }}</strong> <span class="text-xs text-gray-400">· {{ $item->created_at->diffForHumans() }}</span></p></div>
        <p class="whitespace-pre-line">{{ $item->note }}</p>
        @foreach($item->files ?? [] as $i => $file)<a href="/admin/badges/requests/{{ $item->id }}/file/{{ $i }}" class="block text-indigo-600 text-xs">⬇ {{ $file['name'] }}</a>@endforeach
        @if($item->status === 'pending')
        <form method="POST" action="/admin/badges/requests/{{ $item->id }}" class="flex flex-wrap gap-2">
            @csrf
            <input name="reason" maxlength="300" placeholder="Reason (sent if rejected)" class="flex-1 min-w-0 rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-1.5">
            <button name="decision" value="approve" class="px-3 rounded-lg bg-green-600 text-white font-semibold">Approve</button>
            <button name="decision" value="reject" class="px-3 rounded-lg bg-red-600 text-white font-semibold">Reject</button>
        </form>
        @elseif($item->reason)
        <p class="text-xs text-gray-400">Reason: {{ $item->reason }}</p>
        @endif
    </div>
    @empty
    <p class="text-gray-400 text-sm py-8 text-center">No {{ $status }} requests.</p>
    @endforelse
    {{ $requests->links() }}
</div>
@endsection
