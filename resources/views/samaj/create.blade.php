@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Create a Samaj – Nkhoj')

@section('content')
<div class="max-w-2xl mx-auto">
    <div class="mb-6">
        <h1 class="text-2xl font-black text-gray-900 dark:text-white">Create a Samaj</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Bring people together around something you care about.</p>
    </div>

    <form method="POST" action="/samaj" enctype="multipart/form-data" class="space-y-4">
        @csrf

        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6 space-y-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Name <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="120"
                       class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400"
                       placeholder="e.g. Kathmandu Trail Runners">
                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Description</label>
                <textarea name="description" rows="4" maxlength="3000"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none"
                          placeholder="What's this Samaj about?">{{ old('description') }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Mission</label>
                <textarea name="mission" rows="2" maxlength="2000"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none"
                          placeholder="e.g. Helping newly-arrived Jhapali workers in Ansan find housing and answer EPS questions">{{ old('mission') }}</textarea>
                <p class="text-xs text-gray-400 mt-1">This is usually the first thing someone reads before asking to join — a full sentence works better than a one-word answer.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Goals</label>
                <textarea name="goals" rows="2" maxlength="2000"
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none"
                          placeholder="e.g. Hold a monthly meetup and build a shared directory of trusted local services">{{ old('goals') }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Topic</label>
                <select name="category_id" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                    <option value="">— No specific topic —</option>
                    @foreach($topics as $t)
                    <option value="{{ $t->id }}" {{ old('category_id') == $t->id ? 'selected' : '' }}>{{ $t->icon }} {{ $t->name_en }}</option>
                        @foreach($t->children as $sub)
                        <option value="{{ $sub->id }}" {{ old('category_id') == $sub->id ? 'selected' : '' }}>&nbsp;&nbsp;↳ {{ $sub->icon }} {{ $sub->name_en }}</option>
                        @endforeach
                    @endforeach
                </select>
                @error('category_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Cover image</label>
                <input type="file" name="cover" accept="image/*"
                       class="w-full text-sm text-gray-600 dark:text-gray-400 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-emerald-50 file:text-emerald-700 dark:file:bg-emerald-900/30 dark:file:text-emerald-400 file:text-sm file:font-semibold hover:file:bg-emerald-100">
                @error('cover')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Privacy</label>
                <div class="space-y-2">
                    @foreach(['public' => ['Public', 'Anyone can see and join.'], 'closed' => ['Closed', 'Anyone can see it, but joining needs approval.'], 'secret' => ['Secret', 'Only members can see its posts.']] as $val => [$label, $desc])
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-gray-200 dark:border-gray-600 cursor-pointer has-[:checked]:border-emerald-400 has-[:checked]:bg-emerald-50 dark:has-[:checked]:bg-emerald-900/20">
                        <input type="radio" name="privacy" value="{{ $val }}" {{ old('privacy', 'public') === $val ? 'checked' : '' }} class="mt-1">
                        <span>
                            <span class="block text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $label }}</span>
                            <span class="block text-xs text-gray-400">{{ $desc }}</span>
                        </span>
                    </label>
                    @endforeach
                </div>
                @error('privacy')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="require_post_approval" value="1" {{ old('require_post_approval') ? 'checked' : '' }} class="rounded border-gray-300">
                <span class="text-sm text-gray-700 dark:text-gray-300">Members' posts need admin approval before they're visible</span>
            </label>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Member post limit (per day)</label>
                <input type="number" name="member_post_limit_per_day" min="0" max="1000"
                       value="{{ old('member_post_limit_per_day', $defaults['default_member_post_limit_per_day']) }}"
                       class="w-32 px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                <p class="text-xs text-gray-400 mt-1">How many posts an ordinary member can make a day. Admins and moderators are never limited. 0 = unlimited.</p>
                @error('member_post_limit_per_day')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6">
            <p class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">Modules</p>
            <p class="text-xs text-gray-400 mb-3">Turn on the features this Samaj uses. You can change these any time in Settings.</p>
            <div class="space-y-2">
                @foreach(['module_qna' => ['Q&A', $defaults['default_module_qna']], 'module_articles' => ['Articles', $defaults['default_module_articles']], 'module_timeline' => ['Timeline', $defaults['default_module_timeline']], 'module_proposals' => ['Proposals', $defaults['default_module_proposals']], 'module_events' => ['Events', $defaults['default_module_events']], 'module_aid' => ['Mutual aid board', $defaults['default_module_aid']], 'module_resources' => ['Local resources directory', $defaults['default_module_resources']], 'module_chapters' => ['Regional chapters', $defaults['default_module_chapters']]] as $field => [$label, $default])
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="{{ $field }}" value="1" {{ old($field, $default) ? 'checked' : '' }} class="rounded border-gray-300">
                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ $label }}</span>
                </label>
                @endforeach
            </div>
        </div>

        <button type="submit" class="w-full py-3 rounded-2xl font-bold text-white text-sm transition-all"
                style="background:linear-gradient(135deg,#059669,#0d9488)">Create Samaj</button>
    </form>
</div>
@endsection
