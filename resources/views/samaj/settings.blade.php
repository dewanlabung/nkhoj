@extends('layouts.app')
@section('shell', 'off')
@section('title', $samaj->name . ' Settings – Nkhoj')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="/samaj/{{ $samaj->slug }}" class="text-sm text-emerald-600 font-semibold">← Back to {{ $samaj->name }}</a>
        <h1 class="text-2xl font-black text-gray-900 dark:text-white mt-2">Samaj Settings</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-400 rounded-xl px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-400 rounded-xl px-4 py-3 text-sm">{{ session('error') }}</div>
    @endif

    <form method="POST" action="/samaj/{{ $samaj->slug }}/settings" enctype="multipart/form-data" class="space-y-4">
        @csrf @method('PUT')

        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6 space-y-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Name</label>
                <input type="text" name="name" value="{{ old('name', $samaj->name) }}" required maxlength="120"
                       class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Description</label>
                <textarea name="description" rows="4" maxlength="3000"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none">{{ old('description', $samaj->description) }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Mission</label>
                <textarea name="mission" rows="2" maxlength="2000"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none">{{ old('mission', $samaj->mission) }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Goals</label>
                <textarea name="goals" rows="2" maxlength="2000"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none">{{ old('goals', $samaj->goals) }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Rules</label>
                <textarea name="rules" rows="4" maxlength="3000" placeholder="Shown to members on the Samaj page"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none">{{ old('rules', $samaj->rules) }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Topic</label>
                <select name="category_id" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                    <option value="">— No specific topic —</option>
                    @foreach($topics as $t)
                    <option value="{{ $t->id }}" {{ old('category_id', $samaj->category_id) == $t->id ? 'selected' : '' }}>{{ $t->icon }} {{ $t->name_en }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Cover image</label>
                @if($samaj->cover_url)
                <div class="flex items-center gap-3 mb-2">
                    <img src="{{ $samaj->cover_url }}" alt="" class="h-12 w-20 object-cover rounded-lg border border-gray-200 dark:border-gray-600">
                    <button type="submit" form="remove-cover-form" onclick="return confirm('Remove the cover photo?')" class="text-xs text-red-500 hover:underline">Remove cover</button>
                </div>
                @endif
                <input type="file" name="cover" accept="image/*"
                       class="w-full text-sm text-gray-600 dark:text-gray-400 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-emerald-50 file:text-emerald-700 dark:file:bg-emerald-900/30 dark:file:text-emerald-400 file:text-sm file:font-semibold hover:file:bg-emerald-100">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Member post limit (per day)</label>
                <input type="number" name="member_post_limit_per_day" min="0" max="1000"
                       value="{{ old('member_post_limit_per_day', $samaj->member_post_limit_per_day) }}"
                       class="w-32 px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                <p class="text-xs text-gray-400 mt-1">How many posts an ordinary member can make a day. Admins and moderators are never limited. 0 = unlimited.</p>
                @error('member_post_limit_per_day')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Privacy</label>
                <div class="space-y-2">
                    @foreach(['public' => 'Public', 'closed' => 'Closed (join needs approval)', 'secret' => 'Secret (members only)'] as $val => $label)
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="privacy" value="{{ $val }}" {{ old('privacy', $samaj->privacy) === $val ? 'checked' : '' }}>
                        <span class="text-sm text-gray-700 dark:text-gray-300">{{ $label }}</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="require_post_approval" value="1" {{ old('require_post_approval', $samaj->require_post_approval) ? 'checked' : '' }} class="rounded border-gray-300">
                <span class="text-sm text-gray-700 dark:text-gray-300">Members' posts need admin approval before they're visible</span>
            </label>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6">
            <p class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">Modules</p>
            <div class="space-y-2">
                @foreach(['module_qna' => 'Q&A', 'module_articles' => 'Articles', 'module_timeline' => 'Timeline', 'module_proposals' => 'Proposals', 'module_events' => 'Events', 'module_aid' => 'Mutual aid board', 'module_resources' => 'Local resources directory', 'module_chapters' => 'Regional chapters'] as $field => $label)
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="{{ $field }}" value="1" {{ old($field, $samaj->$field) ? 'checked' : '' }} class="rounded border-gray-300">
                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ $label }}</span>
                </label>
                @endforeach
            </div>
        </div>

        <button type="submit" class="w-full py-3 rounded-2xl font-bold text-white text-sm" style="background:linear-gradient(135deg,#059669,#0d9488)">Save Settings</button>
    </form>

    <form id="remove-cover-form" method="POST" action="/samaj/{{ $samaj->slug }}/cover" class="hidden">
        @csrf @method('DELETE')
    </form>

    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Invite someone</h2>
        <form method="POST" action="/samaj/{{ $samaj->slug }}/invite" class="flex gap-2">
            @csrf
            <input type="text" name="username" required placeholder="username"
                   class="flex-1 px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
            <button class="px-4 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Invite</button>
        </form>
        @error('username')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Admins & Moderators</h2>
        <div class="space-y-2">
            @foreach($samaj->admins as $a)
            <div class="flex items-center justify-between">
                <span class="text-sm text-gray-700 dark:text-gray-300">
                    {{ $a->user->name ?? 'Unknown' }}
                    @if($a->user_id === $samaj->created_by_id)<span class="text-xs text-emerald-600 font-semibold">(owner)</span>@endif
                </span>
                <div class="flex items-center gap-2">
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/admins/{{ $a->user_id }}/role">
                        @csrf
                        <select name="role" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1">
                            @foreach(['admin', 'moderator', 'editor'] as $role)
                            <option value="{{ $role }}" {{ $a->role === $role ? 'selected' : '' }}>{{ ucfirst($role) }}</option>
                            @endforeach
                        </select>
                    </form>
                    @if($a->user_id !== auth()->id() && $a->user_id !== $samaj->created_by_id)
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/admins/{{ $a->user_id }}" onsubmit="return confirm('Remove as admin?')">
                        @csrf @method('DELETE')
                        <button class="text-xs text-red-500 hover:underline">Remove</button>
                    </form>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
        <p class="text-xs text-gray-400 mt-3">The Samaj's creator is its permanent owner and can't be removed or demoted. Approved members can be promoted from the Samaj page's join-request queue, or will appear here once they've joined.</p>
    </div>
</div>
@endsection
