@extends('layouts.app')
@section('shell', 'off')
@section('content')
<div class="max-w-md mx-auto px-4 py-16 text-center">
    @if($done)
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">You are unsubscribed</h1>
        <p class="mt-2 text-sm text-gray-500">We will not send you newsletters. You can turn them on again under Account → Notifications.</p>
        <a href="/" class="mt-6 inline-block text-sm text-brand-600 hover:underline">Back to the site</a>
    @else
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">Stop newsletter emails?</h1>
        <p class="mt-2 text-sm text-gray-500">Account messages, such as password resets, are still sent.</p>
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6">
            @csrf
            <button class="rounded-lg bg-gray-900 dark:bg-white px-5 py-2.5 text-sm font-semibold text-white dark:text-gray-900">Unsubscribe</button>
        </form>
    @endif
</div>
@endsection
