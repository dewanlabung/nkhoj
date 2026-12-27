@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Upload Reel — नखोज')
@section('content')
<div class="max-w-xl mx-auto">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white mb-6 flex items-center gap-2">🎬 Upload a Reel</h1>
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <form action="/reels" method="POST" enctype="multipart/form-data" class="space-y-4"
              x-data="{
                  videoPreview: null, dragOver: false,
                  tags: [],
                  addTag(v) { v = v.trim(); if (v && !this.tags.includes(v)) this.tags.push(v); },
                  removeTag(v) { this.tags = this.tags.filter(t => t !== v); }
              }"
              @submit="$refs.tagsHidden.value = tags.join(', ')">
            @csrf
            <input type="hidden" name="tags" x-ref="tagsHidden" :value="tags.join(', ')">
            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Video *</label>
                <div class="relative border-2 border-dashed rounded-xl p-6 text-center transition-colors cursor-pointer"
                     :class="dragOver ? 'border-brand-500 bg-brand-50 dark:bg-brand-900/20' : 'border-gray-200 dark:border-gray-600 hover:border-brand-400'"
                     @dragover.prevent="dragOver = true"
                     @dragleave="dragOver = false"
                     @drop.prevent="dragOver = false; const f = $event.dataTransfer.files[0]; if(f) { videoPreview = URL.createObjectURL(f); $refs.videoInput.files = $event.dataTransfer.files; }">
                    <template x-if="!videoPreview">
                        <div>
                            <div class="text-4xl mb-2">🎥</div>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Drag & drop your video or <span class="text-brand-500 font-semibold">browse</span></p>
                            <p class="text-xs text-gray-400 mt-1">MP4, MOV, WebM · max 100 MB · portrait recommended</p>
                        </div>
                    </template>
                    <template x-if="videoPreview">
                        <video :src="videoPreview" class="max-h-64 mx-auto rounded-xl" controls playsinline></video>
                    </template>
                    <input type="file" name="video" accept="video/*" required x-ref="videoInput"
                           class="absolute inset-0 opacity-0 cursor-pointer"
                           @change="videoPreview = URL.createObjectURL($event.target.files[0])">
                </div>
                @error('video')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Thumbnail <span class="text-gray-400 font-normal">(optional — auto-generated from video)</span></label>
                <input type="file" name="thumbnail" accept="image/*"
                       class="block w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100 dark:file:bg-brand-900/30 dark:file:text-brand-300">
                @error('thumbnail')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Caption</label>
                <textarea name="description" maxlength="500" rows="2"
                          class="w-full px-4 py-2.5 border border-gray-200 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                          placeholder="What's this reel about?">{{ old('description') }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Tags</label>
                <div class="flex flex-wrap gap-1.5 min-h-[42px] px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 cursor-text" @click="$refs.tagInput.focus()">
                    <template x-for="tag in tags" :key="tag">
                        <span class="flex items-center gap-1 bg-brand-50 dark:bg-brand-900/30 text-brand-600 dark:text-brand-400 border border-brand-200 dark:border-brand-700 rounded-full px-2.5 py-0.5 text-xs font-medium">
                            <span x-text="tag"></span>
                            <button type="button" @click="removeTag(tag)" class="hover:text-red-400 leading-none">×</button>
                        </span>
                    </template>
                    <input x-ref="tagInput" type="text" placeholder="Add tag…"
                        class="flex-1 min-w-[80px] text-sm outline-none bg-transparent dark:text-white placeholder-gray-400"
                        @keydown.enter.prevent="addTag($event.target.value); $event.target.value = ''"
                        @keydown.comma.prevent="addTag($event.target.value); $event.target.value = ''"
                        @keydown.backspace="if (!$event.target.value) removeTag(tags[tags.length-1])">
                </div>
                <p class="text-xs text-gray-400 mt-1">Press Enter or comma to add.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Topic <span class="text-xs font-normal text-gray-400">(optional)</span></label>
                <select name="category_id" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-brand-400">
                    <option value="">— No Topic —</option>
                    @foreach($topics as $t)
                    <option value="{{ $t->id }}" {{ old('category_id') == $t->id ? 'selected' : '' }}>{{ $t->icon }} {{ $t->name_en }}</option>
                    @foreach($t->children as $sub)
                    <option value="{{ $sub->id }}" {{ old('category_id') == $sub->id ? 'selected' : '' }}>&nbsp;&nbsp;↳ {{ $sub->icon }} {{ $sub->name_en }}</option>
                    @endforeach
                    @endforeach
                </select>
                @error('category_id')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="w-full py-3 bg-brand-500 hover:bg-brand-600 text-white font-bold rounded-xl transition-colors">
                Post Reel
            </button>
        </form>
    </div>
</div>
@endsection
