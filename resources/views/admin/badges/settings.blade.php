@extends('layouts.admin')
@section('title', 'Badge settings')
@section('content')
@include('admin.badges._tabs')
<form method="POST" action="/admin/badges/settings" class="max-w-xl bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-3 text-sm text-gray-700 dark:text-gray-200">
    @csrf @method('PUT')
    <h2 class="font-bold text-gray-900 dark:text-white">Show badges beside names on</h2>
    @foreach(\App\Services\Badges\BadgeService::PLACES as $key => $label)
    <label class="flex items-center gap-2"><input type="checkbox" name="places[]" value="{{ $key }}" @checked(in_array($key, $settings['places']))> {{ $label }}</label>
    @endforeach
    <label class="block">How many beside each name <input type="number" name="max" min="1" max="10" value="{{ $settings['max'] }}" class="w-20 rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-2 py-1"></label>
    <label class="flex items-center gap-2"><input type="checkbox" name="requests" value="1" @checked($settings['requests'])> Accept badge requests</label>
    <label class="flex items-center gap-2"><input type="checkbox" name="selling" value="1" @checked($settings['selling'])> Sell badges for wallet coins</label>
    <p class="rounded-lg bg-amber-50 text-amber-800 px-3 py-2 text-xs">The wallet’s “buy coins” button currently adds coins without any payment, so members could get paid badges free. Keep selling off until a real payment gateway is connected.</p>
    <p class="text-xs text-gray-400">Automatic badges and expiry run hourly if your host runs Laravel’s scheduler (cron). Without it, use “Check automatic badges now”. Members are also checked when they open the Badges page.</p>
    <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white font-semibold">Save</button>
</form>
@endsection
