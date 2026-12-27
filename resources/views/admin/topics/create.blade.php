@extends('layouts.admin')
@section('title', $topic->exists ? 'Edit Topic' : 'Add New Topic')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $input = 'w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-brand-500';
    $allowed = $topic->allowed_post_types ?? [];
    $icons = [
        'General'    => ['#','📁','🏷️','🔖','⭐','❤️','🔥','⚡','✨','💡','🚩','📌','🧭','🌐','📍','🏠','📰','💬','📣','🔔','❓','ℹ️','✅','🏆','🎁','🎉'],
        'Work'       => ['💼','🏢','🏛️','📊','📈','📉','🖥️','📅','🕐','💰','📋','🗂️','📝','🛒'],
        'Technology' => ['💻','🤖','📱','⌚','🔌','🔧','🛰️','🧪'],
        'Travel'     => ['✈️','🏖️','🏕️','🗺️','🧳','🚆','🚗'],
        'Food'       => ['🍔','🍕','🍳','🎂','☕','🍷'],
        'Lifestyle'  => ['❤️‍🔥','🏋️','🧘','📚','🎬','🎵','📷','🎮'],
        'Life in Korea' => ['🗣️','🛂','🏥','🏦','🧾','🪪','⚖️','👷','🏢','🏠','🖥️','🚗','🛒','💰'],
    ];
@endphp

@section('content')
<div class="flex items-center justify-between mb-4">
    <div>
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">{{ $topic->exists ? 'Edit Topic' : 'Add New Topic' }}</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">Members pick a topic when they post and browse it on its own page.</p>
    </div>
    <a href="/admin/topics" class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">← Go Back</a>
</div>

@if($errors->any())
<div class="bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 rounded-lg px-4 py-3 text-sm mb-4">
    <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif

<form method="POST" action="{{ $topic->exists ? '/admin/topics/' . $topic->id : '/admin/topics' }}" enctype="multipart/form-data" class="space-y-5">
    @csrf
    @if($topic->exists) @method('PUT') @endif

    <div class="{{ $card }} p-5 space-y-4">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white flex items-center gap-2">🗂️ Topic</h2>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Name (English) *</label>
                <input type="text" name="name_en" value="{{ old('name_en', $topic->name_en) }}" required class="{{ $input }}">
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Name (Nepali)</label>
                <input type="text" name="name_ne" value="{{ old('name_ne', $topic->name_ne) }}" class="{{ $input }}">
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Web Address</label>
                <input type="text" name="slug" value="{{ old('slug', $topic->slug) }}" placeholder="auto" class="{{ $input }}">
                <p class="text-xs text-gray-400 mt-1">Lowercase letters, numbers and dashes. Leave it empty to make it from the name.</p>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Parent Topic</label>
                <select name="parent_id" class="{{ $input }}">
                    <option value="">None</option>
                    @foreach($parents as $p)
                    <option value="{{ $p->id }}" @selected(old('parent_id', $topic->parent_id) == $p->id)>{{ $p->name_en }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Choose one to make this a sub-topic. Its posts also show on the parent topic's page.</p>
            </div>
        </div>
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Description</label>
            <textarea name="description" rows="2" class="{{ $input }}">{{ old('description', $topic->description) }}</textarea>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Order</label>
                <input type="number" name="sort_order" value="{{ old('sort_order', $topic->sort_order ?? 0) }}" class="{{ $input }}">
                <p class="text-xs text-gray-400 mt-1">Lower numbers appear first.</p>
            </div>
            <div class="flex items-end gap-6">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $topic->exists ? $topic->is_active : true)) class="w-4 h-4 rounded accent-brand-500">
                    <span class="text-sm text-gray-700 dark:text-gray-300 font-medium">Enabled</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="is_featured" value="0">
                    <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $topic->is_featured)) class="w-4 h-4 rounded accent-brand-500">
                    <span class="text-sm text-gray-700 dark:text-gray-300 font-medium">Featured</span>
                </label>
            </div>
        </div>
        <p class="text-xs text-gray-400">When off, the topic can't be chosen, its page is closed and its label is hidden. Featured topics show in the topic bar above the news feed.</p>
    </div>

    <div class="{{ $card }} p-5 space-y-4">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white flex items-center gap-2">🎨 Appearance</h2>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Color</label>
                <input type="color" name="color" value="{{ old('color', $topic->color ?: '#6366f1') }}" class="w-16 h-9 rounded border border-gray-300 dark:border-gray-600 cursor-pointer p-0.5 bg-transparent">
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Cover Image</label>
                <input type="file" name="cover_image_file" accept="image/*" class="text-sm text-gray-600 dark:text-gray-300">
                @if($topic->cover_image)<img src="{{ $topic->cover_image }}" class="mt-2 h-16 rounded-lg object-cover">@endif
            </div>
        </div>
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-2">Icon</label>
            <div x-data="{ icon: @js(old('icon', $topic->icon ?: '#')) }">
                <input type="hidden" name="icon" :value="icon">
                <div class="max-h-48 overflow-y-auto border border-gray-200 dark:border-gray-700 rounded-lg p-3 space-y-3">
                    @foreach($icons as $group => $emojis)
                    <div>
                        <p class="text-[10px] uppercase tracking-wide text-gray-400 mb-1">{{ $group }}</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($emojis as $emoji)
                            <button type="button" @click="icon = '{{ $emoji }}'"
                                :class="icon === '{{ $emoji }}' ? 'bg-brand-500 text-white' : 'bg-gray-50 dark:bg-gray-700'"
                                class="w-8 h-8 rounded-lg flex items-center justify-center text-base">{{ $emoji }}</button>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="{{ $card }} p-5 space-y-4">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white flex items-center gap-2">🛡️ Who Can Post</h2>
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Members Who Can Choose This Topic</label>
            <select name="who_can_post" class="{{ $input }} max-w-xs">
                @foreach(\App\Domains\Blog\Models\Category::WHO_CAN_POST as $key => $label)
                <option value="{{ $key }}" @selected(old('who_can_post', $topic->who_can_post ?: 'everyone') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="text-xs text-gray-400 mt-1">Other members don't see this topic in the picker. Admins and editors can always use it.</p>
        </div>
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-2">Allowed Post Types</label>
            <div class="grid grid-cols-3 gap-2">
                @foreach(\App\Domains\Admin\Http\Controllers\TopicAdminController::POST_TYPES as $key => $label)
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="allowed_post_types[]" value="{{ $key }}" @checked(in_array($key, old('allowed_post_types', $allowed))) class="rounded accent-brand-500">
                    {{ $label }}
                </label>
                @endforeach
            </div>
            <p class="text-xs text-gray-400 mt-1">Leave every box empty to allow all kinds of posts.</p>
        </div>
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="hidden" name="posts_need_approval" value="0">
            <input type="checkbox" name="posts_need_approval" value="1" @checked(old('posts_need_approval', $topic->posts_need_approval)) class="w-4 h-4 rounded accent-brand-500">
            <span class="text-sm text-gray-700 dark:text-gray-300 font-medium">Posts Need Approval</span>
            <span class="text-xs text-gray-400">New posts in this topic wait for staff.</span>
        </label>
    </div>

    <div class="flex justify-end">
        <button type="submit" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">Save Changes</button>
    </div>
</form>
@endsection
