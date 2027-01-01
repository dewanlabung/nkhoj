@extends('layouts.account')
@section('title', 'Personal Info')

@section('main')
<div class="space-y-5">

    {{-- Avatar --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-5">Profile Photo</h2>
        <div class="flex items-center gap-5 flex-wrap">
            @if($user->avatar_url)
            <img src="{{ $user->avatar_url }}" class="w-20 h-20 rounded-full object-cover" alt="">
            @else
            <div class="w-20 h-20 rounded-full bg-gradient-to-br from-brand-400 to-brand-600 flex items-center justify-center text-white text-3xl font-bold">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </div>
            @endif
            <form method="POST" action="/account/avatar" enctype="multipart/form-data" class="flex items-center gap-3">
                @csrf
                <label class="cursor-pointer px-4 py-2 text-sm font-semibold border border-gray-200 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 transition-colors">
                    <input type="file" name="avatar" accept="image/*" class="sr-only" onchange="this.form.submit()">
                    Upload Photo
                </label>
                <p class="text-xs text-gray-400">JPG, PNG, GIF up to 2 MB</p>
            </form>
        </div>
    </div>

    {{-- Personal details --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-5">Personal Details</h2>
        <form method="POST" action="/account/personal-info" class="space-y-4">
            @csrf @method('PATCH')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">First Name</label>
                    <input type="text" name="first_name" value="{{ old('first_name', $user->first_name) }}"
                        class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Last Name</label>
                    <input type="text" name="last_name" value="{{ old('last_name', $user->last_name) }}"
                        class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Display Name <span class="text-red-400">*</span></label>
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Username</label>
                <div class="flex">
                    <span class="inline-flex items-center px-3 py-2.5 border border-r-0 border-gray-200 dark:border-gray-600 rounded-l-xl bg-gray-50 dark:bg-gray-700 text-gray-400 text-sm">@</span>
                    <input type="text" name="username" value="{{ old('username', $user->username) }}" pattern="[a-zA-Z0-9_\-]+" placeholder="yourname"
                        class="flex-1 border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-r-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
            </div>
            @php $accounts = $accounts ?? []; @endphp
            @if($accounts['show_bio'] ?? true)
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Bio</label>
                <textarea name="bio" rows="3" maxlength="500" placeholder="Tell us about yourself..."
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none">{{ old('bio', $user->bio) }}</textarea>
                <p class="text-xs text-gray-400 mt-1">Max 500 characters</p>
            </div>
            @endif
            @if($accounts['show_website'] ?? true)
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Website</label>
                <input type="url" name="website" value="{{ old('website', $user->website) }}" placeholder="https://..."
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>
            @endif
            @if($accounts['show_relationship_status'] ?? true)
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Relationship Status</label>
                <select name="relationship_status"
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <option value="">— Not shown —</option>
                    @foreach(['single' => 'Single', 'in_a_relationship' => 'In a relationship', 'engaged' => 'Engaged', 'married' => 'Married', 'complicated' => "It's complicated"] as $value => $label)
                    <option value="{{ $value }}" @selected(old('relationship_status', $user->relationship_status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            @if($accounts['show_work_info'] ?? true)
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Work Info</label>
                <input type="text" name="work_info" value="{{ old('work_info', $user->work_info) }}" maxlength="150" placeholder="e.g. Software Engineer at Acme"
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>
            @endif
            @if($accounts['show_education_info'] ?? true)
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Education Info</label>
                <input type="text" name="education_info" value="{{ old('education_info', $user->education_info) }}" maxlength="150" placeholder="e.g. Tribhuvan University"
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>
            @endif
            @php
                $socialDefs = ['twitter' => 'X (Twitter)', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'];
                $userSocialLinks = $user->social_links ?? [];
            @endphp
            @if(count($accounts['social_platforms'] ?? []))
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Social Links</label>
                <div class="space-y-2">
                    @foreach($accounts['social_platforms'] as $platform)
                    @if(isset($socialDefs[$platform]))
                    <input type="url" name="social_links[{{ $platform }}]" value="{{ old('social_links.' . $platform, $userSocialLinks[$platform] ?? '') }}"
                        placeholder="{{ $socialDefs[$platform] }} URL"
                        class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    @endif
                    @endforeach
                </div>
            </div>
            @endif
            @if($accounts['allow_lock_profile'] ?? true)
            <div class="flex items-center px-3.5 py-3 border border-gray-200 dark:border-gray-600 rounded-xl" x-data="{ on: {{ old('is_private', $user->is_private) ? 'true' : 'false' }} }">
                <div class="flex-1 min-w-0 pr-4">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200">Lock Profile</p>
                    <p class="text-xs text-gray-400 mt-0.5">New followers must be approved by you before they can see your profile and posts.</p>
                </div>
                <button type="button" @click="on = !on"
                    :class="on ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600'"
                    class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors duration-200">
                    <span :class="on ? 'translate-x-4' : 'translate-x-0.5'" class="inline-block mt-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200"></span>
                </button>
                <input type="hidden" name="is_private" :value="on ? '1' : '0'">
            </div>
            @endif
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1.5">Country</label>
                <select name="country_code" id="country"
                    class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <option value="">— Not shown —</option>
                    @foreach(config('countries') as $code => $countryName)
                    <option value="{{ $code }}" @selected(old('country_code', $user->country_code) === $code)>{{ $countryName }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">The flag appears next to your name on your public profile.</p>
            </div>
            <div class="pt-2">
                <button type="submit" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-xl">Save Changes</button>
            </div>
        </form>
    </div>

    {{-- Custom fields (Admin > Customization > Custom Fields) --}}
    @if($customFields->isNotEmpty())
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-5">More About You</h2>
        <form method="POST" action="/account/custom-fields" class="space-y-4">
            @csrf @method('PATCH')
            @foreach($customFields as $field)
            @include('partials.custom-field-input', [
                'field' => $field,
                'inputClass' => 'w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500',
            ])
            @endforeach
            <div class="pt-2">
                <button type="submit" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-xl">Save Changes</button>
            </div>
        </form>
    </div>
    @endif

    {{-- Email (read-only) --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">Email Address</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Your email is used for sign-in and notifications.</p>
        <div class="flex items-center gap-3">
            <div class="flex-1 border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 rounded-xl px-3 py-2.5 text-sm text-gray-700 dark:text-gray-300 font-mono">
                {{ $user->email }}
            </div>
            @if($user->email_verified_at)
            <span class="text-xs text-green-600 dark:text-green-400 font-semibold flex items-center gap-1">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                Verified
            </span>
            @else
            <span class="text-xs text-yellow-600 dark:text-yellow-400 font-semibold">Unverified</span>
            @endif
        </div>

        <form method="POST" action="/privacy/user/{{ $user->id }}" class="mt-4 flex items-center gap-3">
            @csrf @method('PATCH')
            <label for="email_visibility" class="text-sm text-gray-600 dark:text-gray-300">Who can see this email on your profile</label>
            <select name="visibility" id="email_visibility" onchange="this.form.submit()"
                class="border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="public" @selected($user->email_visibility === 'public')>Everyone</option>
                <option value="friends" @selected($user->email_visibility === 'friends')>Friends (mutual follows)</option>
                <option value="only_me" @selected($user->email_visibility === 'only_me')>Only me</option>
            </select>
        </form>
    </div>

    {{-- Last seen / online status visibility --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">Last Seen &amp; Online Status</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Controls the "Last seen" label and green online dot on your profile.</p>

        <form method="POST" action="/privacy/user-last-seen/{{ $user->id }}" class="flex items-center gap-3">
            @csrf @method('PATCH')
            <label for="last_seen_visibility" class="text-sm text-gray-600 dark:text-gray-300">Who can see this</label>
            <select name="visibility" id="last_seen_visibility" onchange="this.form.submit()"
                class="border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="public" @selected($user->last_seen_visibility === 'public')>Everyone</option>
                <option value="friends" @selected($user->last_seen_visibility === 'friends')>Friends (mutual follows)</option>
                <option value="only_me" @selected($user->last_seen_visibility === 'only_me')>Only me</option>
            </select>
        </form>
    </div>
</div>
@endsection
