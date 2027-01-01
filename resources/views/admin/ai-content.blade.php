@extends('layouts.admin')
@section('title', 'AI Content')

@section('content')

@if(session('success'))
<div class="mb-4 px-4 py-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-300 rounded-xl text-sm">
    {{ session('success') }}
</div>
@endif

@if(session('error'))
<div class="mb-4 px-4 py-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-xl text-sm">
    {{ session('error') }}
</div>
@endif

<div x-data="{ tab: '{{ in_array(request('tab'), ['settings', 'posts', 'recipes', 'questions']) ? request('tab') : 'posts' }}' }">

{{-- Header --}}
<div class="mb-4">
    <h1 class="text-xl font-bold text-gray-900 dark:text-white">AI Content Generator</h1>
    <p class="text-xs text-gray-400 mt-0.5">One Gemini key, categorized settings, and a topics/drafts workspace per content module.</p>
</div>

{{-- Tabs --}}
<div class="flex gap-1 border-b border-gray-200 dark:border-gray-700 mb-6 overflow-x-auto">
    <button type="button" @click="tab = 'settings'"
        :class="tab === 'settings' ? 'border-brand-500 text-brand-600 dark:text-brand-400' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700'"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap">⚙️ Settings</button>
    <button type="button" @click="tab = 'posts'"
        :class="tab === 'posts' ? 'border-brand-500 text-brand-600 dark:text-brand-400' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700'"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap">📝 Posts ({{ $topics->count() }})</button>
    <button type="button" @click="tab = 'questions'"
        :class="tab === 'questions' ? 'border-brand-500 text-brand-600 dark:text-brand-400' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700'"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap">❓ Questions ({{ $questionTopics->count() }})</button>
    <button type="button" @click="tab = 'recipes'"
        :class="tab === 'recipes' ? 'border-brand-500 text-brand-600 dark:text-brand-400' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700'"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap">🍲 Recipes ({{ $recipeTopics->count() }})</button>
</div>

{{-- ═══════════════════ SETTINGS TAB ═══════════════════ --}}
<div x-show="tab === 'settings'" x-cloak class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm mb-4 flex items-center gap-2">
                <span class="text-lg">🤖</span> Gemini API
            </h2>
            <form method="POST" action="/admin/ai-content/settings" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">API Key</label>
                    <input type="password" name="gemini_api_key" value="{{ $geminiKey }}"
                        placeholder="AIza..."
                        class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <p class="text-xs text-gray-400 mt-1">Get free key at <a href="https://aistudio.google.com" target="_blank" class="text-brand-500 underline">aistudio.google.com</a>. Shared by every module below.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Model</label>
                    <select name="gemini_model" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        @foreach($geminiModels as $value => $label)
                            <option value="{{ $value }}" {{ $geminiModel === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                        @unless(array_key_exists($geminiModel, $geminiModels))
                            <option value="{{ $geminiModel }}" selected>{{ $geminiModel }}</option>
                        @endunless
                    </select>
                </div>
                <label class="flex items-start gap-2 text-xs text-gray-600 dark:text-gray-400">
                    <input type="checkbox" name="ai_generate_images" value="1" {{ $aiImages ? 'checked' : '' }} class="mt-0.5 rounded border-gray-300">
                    <span>Make a featured image for each post draft with Gemini. Billed to this API key by Google.</span>
                </label>

                <div class="pt-3 mt-3 border-t border-gray-100 dark:border-gray-700">
                    <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-3">Per-module limits</p>

                    <div class="space-y-3">
                        <label class="block text-xs text-gray-600 dark:text-gray-400">📝 AI thumbnail backgrounds per day, site-wide (0 turns the button off)
                            <input type="number" name="ai_thumbnail_daily_limit" min="0" max="200" value="{{ app(\App\Services\SiteSettingsService::class)->get()['ai_thumbnail_daily_limit'] ?? \App\Domains\Blog\Http\Controllers\ThumbnailAiController::DEFAULT_DAILY_LIMIT }}" class="mt-1 w-full rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white px-3 py-2">
                        </label>
                        <label class="block text-xs text-gray-600 dark:text-gray-400">📝 Nepali drafts from government notices per day (0 turns it off)
                            <input type="number" name="gov_ai_daily_limit" min="0" max="200" value="{{ app(\App\Services\SiteSettingsService::class)->get()['gov_ai_daily_limit'] ?? \App\Domains\GovInfo\Services\NepaliDraftWriter::DEFAULT_DAILY_LIMIT }}" class="mt-1 w-full rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white px-3 py-2">
                        </label>

                        <div class="rounded-lg bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-800 p-3">
                            <label class="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300 font-medium">
                                <input type="checkbox" name="ai_recipe_enabled" value="1" {{ $aiRecipeEnabled ? 'checked' : '' }} class="mt-0.5 rounded border-gray-300">
                                <span>🍲 Turn on AI recipe generation (off by default)</span>
                            </label>
                            <p class="text-xs text-gray-400 mt-1 ml-6">The scheduled run and "Run All" on the Recipes tab do nothing while this is off.</p>
                            <label class="block text-xs text-gray-600 dark:text-gray-400 mt-2 ml-6">AI recipes per day, site-wide (0 turns it off)
                                <input type="number" name="ai_recipe_daily_limit" min="0" max="50" value="{{ $aiRecipeDailyLimit }}" class="mt-1 w-full rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white px-3 py-2">
                            </label>
                        </div>

                        <div class="rounded-lg bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-800 p-3">
                            <label class="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300 font-medium">
                                <input type="checkbox" name="ai_complete_posts_enabled" value="1" {{ $aiCompletePostsEnabled ? 'checked' : '' }} class="mt-0.5 rounded border-gray-300">
                                <span>✨ Run "Complete All Flagged" (SEO/FAQ/sources) on a daily schedule (off by default)</span>
                            </label>
                            <p class="text-xs text-gray-400 mt-1 ml-6">Up to 20 flagged posts per day, same rule as the manual button on the Posts tab: never invents facts, marks sources "none" rather than guessing.</p>
                        </div>

                        <div class="rounded-lg bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-800 p-3">
                            <label class="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300 font-medium">
                                <input type="checkbox" name="ai_question_enabled" value="1" {{ $aiQuestionEnabled ? 'checked' : '' }} class="mt-0.5 rounded border-gray-300">
                                <span>❓ Turn on AI question generation (off by default)</span>
                            </label>
                            <p class="text-xs text-gray-400 mt-1 ml-6">Published AI-drafted questions always carry a visible "AI-suggested" badge — a question implies a real person has that problem, unlike a post or recipe.</p>
                            <label class="block text-xs text-gray-600 dark:text-gray-400 mt-2 ml-6">AI questions per day, site-wide (0 turns it off)
                                <input type="number" name="ai_question_daily_limit" min="0" max="50" value="{{ $aiQuestionDailyLimit }}" class="mt-1 w-full rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white px-3 py-2">
                            </label>
                        </div>

                        <div class="rounded-lg bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-800 p-3">
                            <label class="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300 font-medium">
                                <input type="checkbox" name="ai_comment_reply_enabled" value="1" {{ $aiCommentReplyEnabled ? 'checked' : '' }} class="mt-0.5 rounded border-gray-300">
                                <span>💬 Turn on AI reply suggestions for comments (off by default)</span>
                            </label>
                            <p class="text-xs text-gray-400 mt-1 ml-6">Admin-only. AI only drafts a suggested reply into the admin's own reply box on a post — it never posts by itself; the admin edits and submits it like any other reply.</p>
                        </div>

                        <div class="rounded-lg bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-800 p-3">
                            <p class="text-xs text-gray-700 dark:text-gray-300 font-medium">📊 AI polls</p>
                            <p class="text-xs text-gray-400 mt-1">No separate switch — check "Attach an AI-generated poll" on a topic in the Posts tab. The poll is created with the draft and reviewed together before publish.</p>
                        </div>
                    </div>
                </div>

                <button class="w-full py-2 bg-gray-800 dark:bg-gray-600 text-white text-sm rounded-lg hover:bg-gray-700 font-medium">Save Settings</button>
            </form>
        </div>

        <div class="bg-blue-50 dark:bg-blue-900/20 rounded-xl border border-blue-100 dark:border-blue-800 p-5 h-fit">
            <p class="text-sm font-semibold text-blue-700 dark:text-blue-300 mb-2">How this is organized</p>
            <ul class="space-y-2 text-xs text-blue-600 dark:text-blue-400 list-disc pl-4">
                <li>One Gemini key/model, shared by every module.</li>
                <li>Each module below has its own enable switch and daily cap, so a runaway cost on one module can't happen on another.</li>
                <li>Every module's topics and draft review live on their own tab — nothing here generates or publishes anything by itself.</li>
            </ul>
            <p class="text-xs font-semibold text-blue-700 dark:text-blue-300 mt-4 mb-2">📡 Useful RSS Feeds (Posts)</p>
            <div class="space-y-1 text-xs text-blue-600 dark:text-blue-400 font-mono">
                <p>TechCrunch AI: feeds.feedburner.com/TechCrunch/</p>
                <p>BBC Health: feeds.bbci.co.uk/news/health/rss.xml</p>
                <p>WHO: who.int/rss-feeds/news-english.xml</p>
                <p>Reuters: feeds.reuters.com/reuters/technologyNews</p>
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════ POSTS TAB ═══════════════════ --}}
<div x-show="tab === 'posts'" x-cloak>

<div class="flex items-center justify-end mb-4">
    <form method="POST" action="/admin/ai-content/run-all">
        @csrf
        <button class="px-4 py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            Run All Now
        </button>
    </form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

{{-- LEFT: Add Topic --}}
<div class="lg:col-span-1 space-y-5">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 dark:text-white text-sm mb-4">+ Add Topic</h2>
        <form method="POST" action="/admin/ai-content/topics" class="space-y-3">
            @csrf
            <input type="text" name="keyword" placeholder="e.g. Nepal AI technology" required
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">

            <select name="category_id" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="">— Category (optional) —</option>
                @foreach($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                @endforeach
            </select>

            <select name="language" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="ne" selected>Nepali only</option>
                <option value="both">Both (English + Nepali)</option>
                <option value="en">English only</option>
            </select>

            <select name="frequency" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="daily">Daily</option>
                <option value="twice_daily">Twice a day (morning and evening)</option>
                <option value="weekly">Weekly</option>
                <option value="manual">Manual only</option>
            </select>

            <textarea name="instructions" rows="4" placeholder="Writing instructions for this topic (optional): audience, angle, what to include"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500"></textarea>

            <input type="url" name="rss_source" placeholder="RSS feed URL (optional)"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">

            <p class="text-xs text-gray-400">See the Settings tab for useful RSS feeds.</p>

            <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                <input type="checkbox" name="attach_poll" value="1" class="rounded border-gray-300">
                📊 Attach an AI-generated poll to each draft from this topic
            </label>

            <button class="w-full py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium">Add Topic</button>
        </form>
    </div>
</div>

{{-- RIGHT: Topics list + AI Drafts --}}
<div class="lg:col-span-2 space-y-6">

    {{-- Active Topics --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Topics ({{ $topics->count() }})</h2>
            <form method="POST" action="/admin/ai-content/topics/switch-to-nepali" onsubmit="return confirm('Switch every topic to Nepali only?')">
                @csrf
                <button class="text-xs px-2 py-1 bg-purple-50 dark:bg-purple-900/30 text-purple-600 dark:text-purple-300 rounded-lg hover:bg-purple-100 font-medium">🇳🇵 Switch all to Nepali</button>
            </form>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-5 py-3">Keyword</th>
                    <th class="text-left px-5 py-3 hidden sm:table-cell">Lang</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Frequency</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Last Run</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                @forelse($topics as $topic)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                    <td class="px-5 py-3">
                        <p class="font-medium text-gray-900 dark:text-white">
                            {{ $topic->keyword }}
                            @if($topic->attach_poll)
                            <span class="ml-1 text-xs" title="Attaches an AI-generated poll to each draft">📊</span>
                            @endif
                        </p>
                        @if($topic->category)
                        <p class="text-xs text-gray-400">{{ $topic->category->name_en }}</p>
                        @endif
                        @if($topic->instructions)
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 line-clamp-2" title="{{ $topic->instructions }}">{{ $topic->instructions }}</p>
                        @endif
                    </td>
                    <td class="px-5 py-3 hidden sm:table-cell">
                        <form method="POST" action="/admin/ai-content/topics/{{ $topic->id }}/language">
                            @csrf
                            <select name="language" onchange="this.form.submit()"
                                class="text-xs rounded-full border-0 py-0.5 pl-2 pr-6 font-medium focus:outline-none focus:ring-2 focus:ring-brand-500 {{ $topic->language === 'ne' ? 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">
                                <option value="ne" {{ $topic->language === 'ne' ? 'selected' : '' }}>NE</option>
                                <option value="both" {{ $topic->language === 'both' ? 'selected' : '' }}>BOTH</option>
                                <option value="en" {{ $topic->language === 'en' ? 'selected' : '' }}>EN</option>
                            </select>
                        </form>
                    </td>
                    <td class="px-5 py-3 hidden md:table-cell text-gray-600 dark:text-gray-300 capitalize">{{ str_replace('_', ' ', $topic->frequency) }}</td>
                    <td class="px-5 py-3 hidden md:table-cell text-gray-400 text-xs">
                        {{ $topic->last_run_at ? $topic->last_run_at->diffForHumans() : 'Never' }}
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <form method="POST" action="/admin/ai-content/topics/{{ $topic->id }}/run">
                                @csrf
                                <button class="text-xs px-2 py-1 bg-brand-50 dark:bg-brand-900/30 text-brand-600 dark:text-brand-400 rounded-lg hover:bg-brand-100 font-medium">▶ Run</button>
                            </form>
                            <form method="POST" action="/admin/ai-content/topics/{{ $topic->id }}/toggle">
                                @csrf
                                <button class="text-xs px-2 py-1 rounded-lg font-medium {{ $topic->is_active ? 'bg-green-50 text-green-600' : 'bg-gray-100 text-gray-400' }} hover:opacity-80">
                                    {{ $topic->is_active ? 'Active' : 'Off' }}
                                </button>
                            </form>
                            <form method="POST" action="/admin/ai-content/topics/{{ $topic->id }}" onsubmit="return confirm('Delete topic?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-8 text-gray-400">No topics yet. Add one on the left.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- AI SEO Completion --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm flex items-center gap-2"><span class="text-lg">✨</span> AI SEO Completion</h2>
            <p class="text-xs text-gray-400 mt-0.5">Fills missing SEO title/description, FAQ and sources on any post — AI-drafted or human-written — from that post's own content only. Never invents facts: marks sources "none" rather than guessing. {{ $flaggedPostsCount }} post(s) currently flagged.</p>
        </div>
        <form method="POST" action="/admin/posts/ai-complete-all" onsubmit="return confirm('Ask AI to fill in missing SEO/FAQ/Sources for up to 20 flagged posts, from each post\'s own content only? This uses your configured Gemini key.')">
            @csrf
            <button class="px-4 py-2 bg-gray-800 dark:bg-gray-600 text-white text-sm rounded-lg hover:bg-gray-700 font-medium whitespace-nowrap">Complete All Flagged</button>
        </form>
    </div>

    {{-- AI Drafts review --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">AI Draft Posts — Review & Publish ({{ $drafts->total() }})</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-5 py-3">Title</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Category</th>
                    <th class="text-left px-5 py-3 hidden sm:table-cell">Created</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                @forelse($drafts as $draft)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                    <td class="px-5 py-3">
                        <a href="/posts/{{ $draft->id }}/edit" class="font-medium text-gray-900 dark:text-white hover:text-brand-600 line-clamp-1 block max-w-xs" target="_blank">
                            {{ $draft->title }}
                        </a>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $draft->sources }}</p>
                    </td>
                    <td class="px-5 py-3 text-gray-500 dark:text-gray-400 hidden md:table-cell text-xs">{{ $draft->category?->name_en ?? '—' }}</td>
                    <td class="px-5 py-3 text-gray-400 text-xs hidden sm:table-cell">{{ $draft->created_at->diffForHumans() }}</td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2">
                            <form method="POST" action="/admin/ai-content/drafts/{{ $draft->id }}/publish">
                                @csrf
                                <button class="text-xs px-2 py-1 bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 rounded-lg hover:bg-green-100 font-medium">Publish</button>
                            </form>
                            <form method="POST" action="/admin/ai-content/drafts/{{ $draft->id }}" onsubmit="return confirm('Delete this draft?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-8 text-gray-400">No AI drafts yet. Run a topic to generate posts.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($drafts->hasPages())
        <div class="px-5 py-3 border-t border-gray-50 dark:border-gray-700">{{ $drafts->links() }}</div>
        @endif
    </div>

</div>
</div>
</div>

{{-- ═══════════════════ QUESTIONS TAB ═══════════════════ --}}
<div x-show="tab === 'questions'" x-cloak>

<div class="flex items-center justify-between mb-4">
    <p class="text-xs text-gray-400">Published AI-drafted questions always carry a visible "AI-suggested" badge. Turn generation on in the Settings tab.</p>
    <form method="POST" action="/admin/ai-content/question-topics/run-all">
        @csrf
        <button class="px-4 py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            Run All Now
        </button>
    </form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

{{-- LEFT: Add Topic --}}
<div class="lg:col-span-1 space-y-5">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 dark:text-white text-sm mb-4">+ Add Question Topic</h2>
        <form method="POST" action="/admin/ai-content/question-topics" class="space-y-3">
            @csrf
            <input type="text" name="keyword" placeholder="e.g. renewing E-9 visa, sending money home" required
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">

            <select name="category_id" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="">— Category (optional) —</option>
                @foreach($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                @endforeach
            </select>

            <select name="language" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="ne" selected>Nepali only</option>
                <option value="both">Both (English + Nepali)</option>
                <option value="en">English only</option>
            </select>

            <select name="frequency" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="weekly" selected>Weekly</option>
                <option value="daily">Daily</option>
                <option value="manual">Manual only</option>
            </select>

            <textarea name="instructions" rows="3" placeholder="Writing instructions (optional): angle, what situation to describe"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500"></textarea>

            <p class="text-xs text-gray-400">No source feed needed — a question topic is a suggested scenario, not a factual claim to check.</p>

            <button class="w-full py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium">Add Topic</button>
        </form>
    </div>
</div>

{{-- RIGHT: Topics list + Drafts --}}
<div class="lg:col-span-2 space-y-6">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Question Topics ({{ $questionTopics->count() }})</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-5 py-3">Keyword</th>
                    <th class="text-left px-5 py-3 hidden sm:table-cell">Lang</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Frequency</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Last Run</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                @forelse($questionTopics as $topic)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                    <td class="px-5 py-3">
                        <p class="font-medium text-gray-900 dark:text-white">{{ $topic->keyword }}</p>
                        @if($topic->category)
                        <p class="text-xs text-gray-400">{{ $topic->category->name_en }}</p>
                        @endif
                        @if($topic->instructions)
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 line-clamp-2" title="{{ $topic->instructions }}">{{ $topic->instructions }}</p>
                        @endif
                    </td>
                    <td class="px-5 py-3 hidden sm:table-cell">
                        <span class="text-xs px-2 py-0.5 rounded-full {{ $topic->language === 'ne' ? 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }} font-medium">
                            {{ strtoupper($topic->language) }}
                        </span>
                    </td>
                    <td class="px-5 py-3 hidden md:table-cell text-gray-600 dark:text-gray-300 capitalize">{{ $topic->frequency }}</td>
                    <td class="px-5 py-3 hidden md:table-cell text-gray-400 text-xs">
                        {{ $topic->last_run_at ? $topic->last_run_at->diffForHumans() : 'Never' }}
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <form method="POST" action="/admin/ai-content/question-topics/{{ $topic->id }}/run">
                                @csrf
                                <button class="text-xs px-2 py-1 bg-brand-50 dark:bg-brand-900/30 text-brand-600 dark:text-brand-400 rounded-lg hover:bg-brand-100 font-medium">▶ Run</button>
                            </form>
                            <form method="POST" action="/admin/ai-content/question-topics/{{ $topic->id }}/toggle">
                                @csrf
                                <button class="text-xs px-2 py-1 rounded-lg font-medium {{ $topic->is_active ? 'bg-green-50 text-green-600' : 'bg-gray-100 text-gray-400' }} hover:opacity-80">
                                    {{ $topic->is_active ? 'Active' : 'Off' }}
                                </button>
                            </form>
                            <form method="POST" action="/admin/ai-content/question-topics/{{ $topic->id }}" onsubmit="return confirm('Delete topic?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-8 text-gray-400">No question topics yet. Add one on the left.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">AI Draft Questions — Review & Publish ({{ $questionDrafts->total() }})</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-5 py-3">Title</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Category</th>
                    <th class="text-left px-5 py-3 hidden sm:table-cell">Created</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                @forelse($questionDrafts as $draft)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                    <td class="px-5 py-3">
                        <a href="/questions/{{ $draft->id }}/edit" class="font-medium text-gray-900 dark:text-white hover:text-brand-600 line-clamp-1 block max-w-xs" target="_blank">
                            {{ $draft->title }}
                        </a>
                        <p class="text-xs text-gray-400 mt-0.5">{{ Str::limit($draft->content, 80) }}</p>
                    </td>
                    <td class="px-5 py-3 text-gray-500 dark:text-gray-400 hidden md:table-cell text-xs">{{ $draft->category?->name_en ?? '—' }}</td>
                    <td class="px-5 py-3 text-gray-400 text-xs hidden sm:table-cell">{{ $draft->created_at->diffForHumans() }}</td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2">
                            <form method="POST" action="/admin/ai-content/question-drafts/{{ $draft->id }}/publish">
                                @csrf
                                <button class="text-xs px-2 py-1 bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 rounded-lg hover:bg-green-100 font-medium">Publish</button>
                            </form>
                            <form method="POST" action="/admin/ai-content/question-drafts/{{ $draft->id }}" onsubmit="return confirm('Delete this draft?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-8 text-gray-400">No AI draft questions yet. Run a topic to generate one.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($questionDrafts->hasPages())
        <div class="px-5 py-3 border-t border-gray-50 dark:border-gray-700">{{ $questionDrafts->links() }}</div>
        @endif
    </div>

</div>
</div>
</div>

{{-- ═══════════════════ RECIPES TAB ═══════════════════ --}}
<div x-show="tab === 'recipes'" x-cloak>

<div class="flex items-center justify-between mb-4">
    <p class="text-xs text-gray-400">Drafts land unpublished for review — nothing goes live on its own. Turn generation on in the Settings tab.</p>
    <form method="POST" action="/admin/ai-content/recipe-topics/run-all">
        @csrf
        <button class="px-4 py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            Run All Now
        </button>
    </form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

{{-- LEFT: Add Topic --}}
<div class="lg:col-span-1 space-y-5">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 dark:text-white text-sm mb-4">+ Add Recipe Topic</h2>
        <form method="POST" action="/admin/ai-content/recipe-topics" class="space-y-3">
            @csrf
            <input type="text" name="keyword" placeholder="e.g. Nepali momo, quick dal bhat" required
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">

            <select name="cuisine_type" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="">— Cuisine (optional) —</option>
                @foreach($recipeCategories as $rc)
                <option value="{{ $rc->name }}">{{ $rc->icon }} {{ $rc->name }}</option>
                @endforeach
            </select>

            <select name="category_id" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="">— Category (optional) —</option>
                @foreach($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                @endforeach
            </select>

            <select name="language" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="ne" selected>Nepali only</option>
                <option value="both">Both (English + Nepali)</option>
                <option value="en">English only</option>
            </select>

            <select name="frequency" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="weekly" selected>Weekly</option>
                <option value="daily">Daily</option>
                <option value="manual">Manual only</option>
            </select>

            <textarea name="instructions" rows="3" placeholder="Writing instructions (optional): dietary notes, angle, what to include"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500"></textarea>

            <p class="text-xs text-gray-400">No source feed needed — a recipe topic is just an idea, not a factual claim to check.</p>

            <button class="w-full py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium">Add Topic</button>
        </form>
    </div>
</div>

{{-- RIGHT: Topics list + Drafts --}}
<div class="lg:col-span-2 space-y-6">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Recipe Topics ({{ $recipeTopics->count() }})</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-5 py-3">Keyword</th>
                    <th class="text-left px-5 py-3 hidden sm:table-cell">Lang</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Frequency</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Last Run</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                @forelse($recipeTopics as $topic)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                    <td class="px-5 py-3">
                        <p class="font-medium text-gray-900 dark:text-white">{{ $topic->keyword }}</p>
                        @if($topic->cuisine_type)
                        <p class="text-xs text-gray-400">{{ $topic->cuisine_type }}{{ $topic->category ? ' · ' . $topic->category->name_en : '' }}</p>
                        @elseif($topic->category)
                        <p class="text-xs text-gray-400">{{ $topic->category->name_en }}</p>
                        @endif
                    </td>
                    <td class="px-5 py-3 hidden sm:table-cell">
                        <span class="text-xs px-2 py-0.5 rounded-full {{ $topic->language === 'ne' ? 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }} font-medium">
                            {{ strtoupper($topic->language) }}
                        </span>
                    </td>
                    <td class="px-5 py-3 hidden md:table-cell text-gray-600 dark:text-gray-300 capitalize">{{ $topic->frequency }}</td>
                    <td class="px-5 py-3 hidden md:table-cell text-gray-400 text-xs">
                        {{ $topic->last_run_at ? $topic->last_run_at->diffForHumans() : 'Never' }}
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <form method="POST" action="/admin/ai-content/recipe-topics/{{ $topic->id }}/run">
                                @csrf
                                <button class="text-xs px-2 py-1 bg-brand-50 dark:bg-brand-900/30 text-brand-600 dark:text-brand-400 rounded-lg hover:bg-brand-100 font-medium">▶ Run</button>
                            </form>
                            <form method="POST" action="/admin/ai-content/recipe-topics/{{ $topic->id }}/toggle">
                                @csrf
                                <button class="text-xs px-2 py-1 rounded-lg font-medium {{ $topic->is_active ? 'bg-green-50 text-green-600' : 'bg-gray-100 text-gray-400' }} hover:opacity-80">
                                    {{ $topic->is_active ? 'Active' : 'Off' }}
                                </button>
                            </form>
                            <form method="POST" action="/admin/ai-content/recipe-topics/{{ $topic->id }}" onsubmit="return confirm('Delete topic?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-8 text-gray-400">No recipe topics yet. Add one on the left.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">AI Draft Recipes — Review & Publish ({{ $recipeDrafts->total() }})</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-5 py-3">Title</th>
                    <th class="text-left px-5 py-3 hidden md:table-cell">Category</th>
                    <th class="text-left px-5 py-3 hidden sm:table-cell">Created</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                @forelse($recipeDrafts as $draft)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                    <td class="px-5 py-3">
                        <a href="/recipe/{{ $draft->id }}/edit" class="font-medium text-gray-900 dark:text-white hover:text-brand-600 line-clamp-1 block max-w-xs" target="_blank">
                            {{ $draft->title }}
                        </a>
                        <p class="text-xs text-gray-400 mt-0.5">{{ count($draft->ingredients ?? []) }} ingredients</p>
                    </td>
                    <td class="px-5 py-3 text-gray-500 dark:text-gray-400 hidden md:table-cell text-xs">{{ $draft->topic?->name_en ?? '—' }}</td>
                    <td class="px-5 py-3 text-gray-400 text-xs hidden sm:table-cell">{{ $draft->created_at->diffForHumans() }}</td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2">
                            <form method="POST" action="/admin/ai-content/recipe-drafts/{{ $draft->id }}/publish">
                                @csrf
                                <button class="text-xs px-2 py-1 bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 rounded-lg hover:bg-green-100 font-medium">Publish</button>
                            </form>
                            <form method="POST" action="/admin/ai-content/recipe-drafts/{{ $draft->id }}" onsubmit="return confirm('Delete this draft?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-8 text-gray-400">No AI draft recipes yet. Run a topic to generate one.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($recipeDrafts->hasPages())
        <div class="px-5 py-3 border-t border-gray-50 dark:border-gray-700">{{ $recipeDrafts->links() }}</div>
        @endif
    </div>

</div>
</div>
</div>

</div>

@endsection
