@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Create Account — nkhoj')

@section('content')
<div class="min-h-[70vh] flex items-center justify-center py-8">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <span class="text-4xl font-black text-brand-600">nkhoj</span>
            <p class="text-gray-500 mt-2">Join Nepal's writing community</p>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8">
            <form method="POST" action="/register" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Full Name</label>
                        <input type="text" name="name" value="{{ old('name') }}" required
                            class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent"
                            placeholder="Ram Sharma">
                        @error('name')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Username</label>
                        <input type="text" name="username" value="{{ old('username') }}" required
                            class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent"
                            placeholder="ramsharma">
                        @error('username')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
                    <input type="email" name="email" value="{{ old('email') }}" required
                        class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent"
                        placeholder="you@example.com">
                    @error('email')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="country" class="block text-sm font-medium text-gray-700 mb-1.5">Country</label>
                    <select name="country_code" id="country" required autocomplete="country"
                        class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                        <option value="">Select your country</option>
                        @foreach(config('countries') as $code => $countryName)
                        <option value="{{ $code }}" @selected(old('country_code') === $code)>{{ $countryName }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-400">Your flag shows beside your name on your profile.</p>
                    @error('country_code')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Password</label>
                    <input type="password" name="password" required
                        class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent"
                        placeholder="Min. 8 characters">
                    @error('password')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Confirm Password</label>
                    <input type="password" name="password_confirmation" required
                        class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent"
                        placeholder="Repeat password">
                </div>
                @foreach($customFields as $field)
                @include('partials.custom-field-input', [
                    'field' => $field,
                    'inputClass' => 'w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent',
                ])
                @error("custom_fields.{$field->id}")<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                @endforeach
                @include('partials.captcha')
            <button type="submit" class="w-full py-3 bg-brand-500 hover:bg-brand-600 text-white font-semibold rounded-xl transition-colors mt-2">
                    Create Account
                </button>
            </form>
            <p class="mt-6 text-center text-sm text-gray-500">
                Already have an account? <a href="/login" class="font-semibold text-brand-600 hover:text-brand-700">Sign in</a>
            </p>
        </div>
    </div>
</div>
@endsection
