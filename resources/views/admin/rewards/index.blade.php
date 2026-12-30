@extends('layouts.admin')
@section('title', 'Points & referrals')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $number = 'w-24 rounded-lg border border-gray-300 dark:border-gray-600 px-2 py-1.5 text-sm text-gray-900 dark:text-white dark:bg-gray-800';
@endphp
<div class="space-y-4">
    <div class="grid lg:grid-cols-2 gap-4">
        <form method="POST" action="/admin/rewards" class="{{ $card }} p-4 space-y-3">
            @csrf
            <h2 class="font-bold text-sm text-gray-900 dark:text-white">What earns coins</h2>
            @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
            @foreach($rules as $reason => $rule)
            <fieldset class="flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                <legend class="w-full text-xs text-gray-500">{{ $rule['label'] }}</legend>
                <label>Coins <input type="number" min="0" max="1000" name="rules[{{ $reason }}][coins]" value="{{ $rule['coins'] }}" class="{{ $number }}"></label>
                <label>Times a day <input type="number" min="0" max="1000" name="rules[{{ $reason }}][daily]" value="{{ $rule['daily'] }}" class="{{ $number }}"></label>
            </fieldset>
            @endforeach
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="referrals_enabled" value="1" @checked($settings['referrals_enabled'])> Invitations are on</label>
            <p class="text-xs text-gray-400">0 coins switches a reward off.</p>
            <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save</button>
        </form>
        <div class="{{ $card }} p-4">
            <h2 class="font-bold text-sm text-gray-900 dark:text-white">Top earners, 7 days</h2>
            <p class="text-xs text-gray-500 mb-2">{{ number_format($paidWeek) }} coins paid in all. A sudden jump is worth a look.</p>
            @forelse($top as $row)<p class="flex justify-between gap-2 py-1 text-sm text-gray-700 dark:text-gray-200"><a href="/profile/{{ $row->username }}" class="truncate">{{ $row->name }}</a><strong>{{ number_format($row->coins) }}</strong></p>
            @empty<p class="text-sm text-gray-400">Nothing yet.</p>@endforelse
        </div>
    </div>
    <div class="{{ $card }} p-4">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Invitations</h2>
        <div class="flex flex-wrap gap-2 text-xs mb-3">
            <a href="/admin/rewards" class="px-3 py-1 rounded-full border {{ !$status ? 'border-indigo-500 text-indigo-600' : 'border-gray-300 text-gray-500' }}">All</a>
            @foreach(['review' => 'Needs review', 'pending' => 'Waiting', 'rewarded' => 'Paid', 'rejected' => 'Rejected', 'revoked' => 'Taken back'] as $key => $label)
            <a href="/admin/rewards?status={{ $key }}" class="px-3 py-1 rounded-full border {{ $status === $key ? 'border-indigo-500 text-indigo-600' : 'border-gray-300 text-gray-500' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
            @endforeach
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($referrals as $r)
            <div class="py-2 flex flex-wrap items-center justify-between gap-2 text-sm text-gray-700 dark:text-gray-200">
                <div class="min-w-0"><p class="break-words">{{ '@' . $r->referrer }} invited {{ '@' . $r->referred }} · <strong>{{ $r->status }}</strong></p>
                    <p class="text-xs text-gray-400">{{ \Illuminate\Support\Carbon::parse($r->created_at)->diffForHumans() }}@if($r->note) · {{ $r->note }}@endif</p></div>
                <div class="flex gap-2">
                    @foreach(['pending' => ['reject' => 'Reject'], 'review' => ['approve' => 'Approve', 'reject' => 'Reject'], 'rewarded' => ['revoke' => 'Take back']][$r->status] ?? [] as $action => $label)
                    <form method="POST" action="/admin/rewards/referrals/{{ $r->id }}/{{ $action }}" onsubmit="return confirm('{{ $label }} this invitation?')">@csrf<button class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-xs font-semibold">{{ $label }}</button></form>
                    @endforeach
                </div>
            </div>
            @empty<p class="text-sm text-gray-400 py-2">No invitations yet.</p>@endforelse
        </div>
        <div class="mt-3">{{ $referrals->links() }}</div>
    </div>
</div>
@endsection
