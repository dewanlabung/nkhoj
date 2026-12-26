@extends('layouts.admin')
@section('title', 'Email')

@section('content')
@php
    $em = $s['email'] ?? [];
    $gmail = \App\Services\Mail\GmailClient::connectedEmail();
    $input = 'w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-brand-500';
    $label = 'text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1.5';
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 sm:p-6';
    $switch = fn (string $model) => '<span class="relative inline-block w-12 h-6 flex-shrink-0">'
        . '<span class="absolute inset-0 rounded-full transition-colors" :class="' . $model . ' ? \'bg-green-500\' : \'bg-gray-200 dark:bg-gray-600\'"></span>'
        . '<span class="absolute top-0.5 left-0.5 w-5 h-5 bg-white rounded-full shadow transition-transform" :class="' . $model . ' ? \'translate-x-6\' : \'\'"></span></span>';
@endphp

@if($errors->any())
    <div class="mb-4 rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 text-sm px-4 py-3">{{ $errors->first() }}</div>
@endif

@if($waiting)
    <div class="mb-4 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-300 text-sm px-4 py-3">
        <p class="font-semibold">{{ $waiting }} background {{ Str::plural('task', $waiting) }} waiting for over 10 minutes.</p>
        <p class="mt-1">Sign-up verification and notification emails wait here. Add this cron job in cPanel, set to run every minute:</p>
        <code class="mt-2 block break-all rounded bg-white/70 dark:bg-black/30 px-2 py-1 text-xs">php {{ base_path('artisan') }} schedule:run</code>
    </div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">

    <form method="POST" action="/admin/email-settings/smtp" class="xl:col-span-2 space-y-6"
          x-data="{ service: @js(old('mail_service', $em['service'])), auth: @js((bool) $em['auth']),
                    ssl: @js(($em['encryption'] ?? 'tls') === 'ssl'), port: @js((string) old('mail_port', $em['port'])),
                    forward: @js((bool) ($em['contact_forward'] ?? false)), show: false }">
        @csrf

        <section class="{{ $card }} space-y-4">
            <h2 class="font-bold text-gray-900 dark:text-white">Sending</h2>

            <div>
                <label class="{{ $label }}" for="mail_service">Send email with</label>
                <select id="mail_service" name="mail_service" x-model="service" class="{{ $input }}">
                    <option value="smtp">SMTP server (recommended)</option>
                    <option value="sendmail">This web server's own mail</option>
                    @if($gmail || $em['service'] === 'gmail-api')
                        <option value="gmail-api">Gmail API{{ $gmail ? ' (' . $gmail . ')' : '' }}</option>
                    @endif
                </select>
            </div>

            <div x-show="service === 'smtp'" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label class="{{ $label }}" for="mail_host">SMTP server</label>
                        <input id="mail_host" name="mail_host" value="{{ old('mail_host', $em['host'] ?? '') }}" placeholder="smtp.gmail.com" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}" for="mail_port">Port</label>
                        <input id="mail_port" type="number" name="mail_port" min="1" max="65535" x-model="port"
                               @input="if (port == 465) ssl = true; if (port == 587) ssl = false" class="{{ $input }}">
                    </div>
                </div>

                <label class="flex items-center justify-between gap-4 cursor-pointer">
                    <span>
                        <span class="block text-sm font-semibold text-gray-700 dark:text-gray-200">SSL encryption</span>
                        <span class="block text-xs text-gray-400">On uses port 465. Off uses TLS on port 587.</span>
                    </span>
                    <input type="checkbox" name="mail_ssl" value="1" class="sr-only" x-model="ssl" @change="port = ssl ? '465' : '587'">
                    {!! $switch('ssl') !!}
                </label>

                <label class="flex items-center justify-between gap-4 cursor-pointer">
                    <span>
                        <span class="block text-sm font-semibold text-gray-700 dark:text-gray-200">Server needs a sign-in</span>
                        <span class="block text-xs text-gray-400">Almost every provider does.</span>
                    </span>
                    <input type="checkbox" name="mail_auth" value="1" class="sr-only" x-model="auth">
                    {!! $switch('auth') !!}
                </label>

                <div x-show="auth" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="mail_username">Username</label>
                        <input id="mail_username" name="mail_username" autocomplete="off" value="{{ old('mail_username', $em['username'] ?? '') }}" placeholder="you@example.com" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}" for="mail_password">Password</label>
                        <div class="flex gap-2">
                            <input id="mail_password" :type="show ? 'text' : 'password'" type="password" name="mail_password" autocomplete="new-password"
                                   placeholder="{{ filled($em['password'] ?? '') ? 'Saved. Leave blank to keep' : 'Password or app password' }}" class="{{ $input }} min-w-0">
                            <button type="button" @click="show = !show" class="text-xs font-semibold text-brand-600 dark:text-brand-400 px-2" x-text="show ? 'Hide' : 'Show'">Show</button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="{{ $card }} space-y-4">
            <h2 class="font-bold text-gray-900 dark:text-white">Sender</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="{{ $label }}" for="mail_from">From address</label>
                    <input id="mail_from" type="email" name="mail_from" value="{{ old('mail_from', $em['from_address'] ?? '') }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="{{ $label }}" for="mail_title">From name</label>
                    <input id="mail_title" name="mail_title" value="{{ old('mail_title', $em['title'] ?? '') }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="{{ $label }}" for="reply_to">Reply-to (optional)</label>
                    <input id="reply_to" type="email" name="reply_to" value="{{ old('reply_to', $em['reply_to'] ?? '') }}" class="{{ $input }}">
                </div>
            </div>

            <label class="flex items-center justify-between gap-4 cursor-pointer border-t border-gray-100 dark:border-gray-700 pt-4">
                <span>
                    <span class="block text-sm font-semibold text-gray-700 dark:text-gray-200">Forward contact form messages</span>
                    <span class="block text-xs text-gray-400">Each message is also emailed to you.</span>
                </span>
                <input type="checkbox" name="contact_forward" value="1" class="sr-only" x-model="forward">
                {!! $switch('forward') !!}
            </label>
            <div x-show="forward">
                <label class="{{ $label }}" for="contact_email">Send them to</label>
                <input id="contact_email" type="email" name="contact_email" value="{{ old('contact_email', $em['contact_email'] ?? '') }}" class="{{ $input }}">
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">Save changes</button>
        </div>
    </form>

    <div class="space-y-6">
        <section class="{{ $card }}">
            <h2 class="font-bold text-gray-900 dark:text-white">Send a test</h2>
            <p class="text-xs text-gray-400 mt-1 mb-3">Uses the saved settings, so save first.</p>
            <form method="POST" action="/admin/email-settings/test" class="space-y-3">
                @csrf
                <input type="email" name="test_email" required value="{{ auth()->user()->email }}" aria-label="Send the test to" class="{{ $input }}">
                <button type="submit" class="w-full px-4 py-2.5 bg-gray-900 dark:bg-gray-600 hover:bg-gray-800 text-white text-sm font-semibold rounded-lg">Send test email</button>
            </form>
        </section>

        <section class="{{ $card }}">
            <h2 class="font-bold text-gray-900 dark:text-white">Gmail API</h2>
            <p class="text-xs text-gray-400 mt-1 mb-3">
                @if($gmail) Connected as {{ $gmail }}. @else An alternative if your host blocks SMTP. Needs Google OAuth. @endif
            </p>
            @if($gmail)
                <form method="POST" action="/admin/gmail/disconnect">@csrf
                    <button type="submit" class="text-sm font-semibold text-red-600">Disconnect</button>
                </form>
            @else
                <a href="/admin/gmail/connect" class="text-sm font-semibold text-brand-600 dark:text-brand-400">Connect Gmail</a>
            @endif
        </section>

        <p class="text-xs text-gray-400">To make new members confirm their address, use <a href="/admin/auth-settings" class="underline">Sign-in settings</a>.</p>
    </div>
</div>
@endsection
