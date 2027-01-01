@extends('layouts.app')
@section('title', $samaj->name . ' – Nkhoj Samaj')

@section('content')
@php
    // A form that redirects back() with a ?tab= hint (e.g. the "similar chapter name"
    // warning) should land on that tab instead of always resetting to Wall — whitelisted
    // against the real tab keys below, since this feeds straight into a JS string.
    $_validTabKeys = ['wall', 'members', 'qna', 'articles', 'events', 'aid', 'resources', 'chapters', 'timeline', 'proposals', 'pending', 'search'];
    $_initialTab = $searchQuery !== '' ? 'search' : (in_array(request()->query('tab'), $_validTabKeys, true) ? request()->query('tab') : 'wall');
@endphp
<div x-data="{ tab: '{{ $_initialTab }}', inviting: false, groupMenu: false }" x-cloak>

<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm overflow-hidden mb-6">
    <div class="h-40 relative" style="background:{{ $samaj->cover_url ? "url('{$samaj->cover_url}') center/cover" : 'linear-gradient(135deg,#059669,#0d9488)' }}"></div>
    <div class="p-5 relative">
        @auth
        @if($membershipStatus === 'approved')
        <div class="absolute top-5 right-5 z-20">
            <button @click="groupMenu = !groupMenu" type="button" aria-label="More options"
                    class="w-9 h-9 flex items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-600">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
            </button>
            <div x-show="groupMenu" x-cloak @click.outside="groupMenu = false" @click="groupMenu = false"
                 class="absolute right-0 mt-2 w-60 max-w-[calc(100vw-2rem)] bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1.5 z-20 text-sm">
                @if($isAdminOrMod)
                <a href="/samaj/{{ $samaj->slug }}/settings" class="block px-4 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">⚙️ Manage your content</a>
                @if($pendingPosts->isNotEmpty() || $pendingMembers->isNotEmpty())
                <button type="button" @click="tab = 'pending'" class="w-full text-left px-4 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">🕓 View pending posts</button>
                @endif
                @endif
                <form method="POST" action="/samaj/{{ $samaj->slug }}/pin">
                    @csrf
                    <button type="submit" class="w-full text-left px-4 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">{{ $isPinned ? '📌 Unpin Samaj' : '📌 Pin Samaj' }}</button>
                </form>
                <form method="POST" action="/samaj/{{ $samaj->slug }}/buddy">
                    @csrf
                    <button type="submit" class="w-full text-left px-4 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">{{ $isBuddy ? '🤝 Stop being a welcome buddy' : '🤝 Become a welcome buddy' }}</button>
                </form>
                <div class="px-4 py-2">
                    <p class="text-xs font-semibold text-gray-400 mb-1">🔔 Notifications</p>
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/notifications" class="space-y-1">
                        @csrf
                        @foreach(\App\Domains\Samaj\Models\SamajMember::notificationLevels() as $val => $label)
                        <button type="submit" name="level" value="{{ $val }}" class="w-full text-left text-xs px-2 py-1 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 {{ $notificationLevel === $val ? 'font-semibold text-emerald-600' : 'text-gray-600 dark:text-gray-300' }}">
                            {{ $notificationLevel === $val ? '✓ ' : '' }}{{ $label }}
                        </button>
                        @endforeach
                    </form>
                </div>
                <button type="button" onclick="submitSamajReport('samaj', {{ $samaj->id }})" class="w-full text-left px-4 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">🚩 Report Samaj</button>
                <button type="button" onclick="navigator.clipboard.writeText('{{ url('/samaj/'.$samaj->slug) }}')" class="w-full text-left px-4 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">🔗 Share</button>
                @if(!$samaj->isOwner(auth()->user()))
                <form method="POST" action="/samaj/{{ $samaj->slug }}/leave" onsubmit="return confirm('Leave this Samaj?')">
                    @csrf
                    <button class="w-full text-left px-4 py-2 text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20">🚪 Leave Samaj</button>
                </form>
                @endif
            </div>
        </div>
        @endif
        @endauth

        <div class="flex items-start justify-between flex-wrap gap-3 pr-10">
            <div class="min-w-0">
                <h1 class="text-xl font-black text-gray-900 dark:text-white">{{ $samaj->name }}</h1>
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">
                    {{ ucfirst($samaj->privacy) }} · {{ $samaj->members_count }} members · {{ $samaj->posts_count }} posts
                    @if($samaj->topic) · {{ $samaj->topic->name_en }} @endif
                </p>

                @if($memberAvatars->isNotEmpty() || ($isAdminOrMod && auth()->check()))
                <div class="relative flex items-center gap-3 mt-2 flex-wrap">
                    @if($memberAvatars->isNotEmpty())
                    <div class="flex items-center">
                        <div class="flex -space-x-2">
                            @foreach($memberAvatars as $m)
                            @if($m->avatar_url)
                            <img src="{{ $m->avatar_url }}" title="{{ $m->name }}" class="w-7 h-7 rounded-full object-cover ring-2 ring-white dark:ring-gray-800">
                            @else
                            <div title="{{ $m->name }}" class="w-7 h-7 rounded-full bg-gray-300 dark:bg-gray-600 ring-2 ring-white dark:ring-gray-800 flex items-center justify-center text-[10px] font-bold text-white">{{ strtoupper(substr($m->name ?? '?', 0, 1)) }}</div>
                            @endif
                            @endforeach
                        </div>
                        @if($samaj->members_count > $memberAvatars->count())
                        <span class="ml-2 text-xs text-gray-400">+{{ $samaj->members_count - $memberAvatars->count() }} more</span>
                        @endif
                    </div>
                    @endif

                    @auth
                    @if($isAdminOrMod)
                    <button @click="inviting = !inviting" type="button" class="px-4 py-1.5 rounded-xl text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">+ Invite</button>
                    {{-- Anchored to the row (which spans the card's full width), not the button itself —
                         the button's own x-position shifts with the avatar count, but the row's right
                         edge is always the card's right edge, so right-0 here never overflows. --}}
                    <div x-show="inviting" x-cloak @click.outside="inviting = false"
                         class="absolute right-0 top-full mt-2 w-64 max-w-[calc(100vw-2rem)] bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 p-3 z-20">
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/invite" class="flex gap-2">
                            @csrf
                            <input type="text" name="username" required placeholder="username"
                                   class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            <button class="px-3 py-1.5 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Invite</button>
                        </form>
                    </div>
                    @endif
                    @endauth
                </div>
                @endif
            </div>

            <div class="flex items-center gap-2 relative">
                @auth
                    @if($membershipStatus === 'approved')
                        @if($isAdminOrMod)
                        <a href="/samaj/{{ $samaj->slug }}/settings" class="px-4 py-2 rounded-xl text-sm font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200">Settings</a>
                        @endif
                    @elseif($membershipStatus === 'pending')
                        <span class="px-4 py-2 rounded-xl text-sm font-semibold bg-amber-50 dark:bg-amber-900/20 text-amber-600">Request pending</span>
                    @elseif($membershipStatus === 'invited')
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/invite/accept">
                            @csrf
                            <button class="px-4 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Accept invite</button>
                        </form>
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/invite/decline">
                            @csrf
                            <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200">Decline</button>
                        </form>
                    @else
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/join">
                            @csrf
                            <button class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">
                                {{ $samaj->privacy === 'public' ? 'Join' : 'Request to Join' }}
                            </button>
                        </form>
                    @endif
                @else
                    <a href="/login" class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Sign in to join</a>
                @endauth
            </div>
        </div>
        @if($samaj->description)
        <p class="text-sm text-gray-600 dark:text-gray-300 mt-3">{{ $samaj->description }}</p>
        @endif
        @if($samaj->mission || $samaj->goals)
        <div class="grid sm:grid-cols-2 gap-3 mt-4">
            @if($samaj->mission)
            <div class="bg-emerald-50 dark:bg-emerald-900/20 rounded-xl p-3">
                <p class="text-xs font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wide mb-1">Mission</p>
                <p class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ $samaj->mission }}</p>
            </div>
            @endif
            @if($samaj->goals)
            <div class="bg-teal-50 dark:bg-teal-900/20 rounded-xl p-3">
                <p class="text-xs font-bold text-teal-700 dark:text-teal-400 uppercase tracking-wide mb-1">Goals</p>
                <p class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ $samaj->goals }}</p>
            </div>
            @endif
        </div>
        @endif
        @if($samaj->rules)
        <details class="mt-3">
            <summary class="text-xs font-semibold text-gray-500 cursor-pointer">Rules</summary>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-2 whitespace-pre-line">{{ $samaj->rules }}</p>
        </details>
        @endif
    </div>

    {{-- Search this Samaj's own Wall/Q&A/Articles --}}
    <form method="GET" action="/samaj/{{ $samaj->slug }}" class="px-3 pb-3">
        <input type="search" name="q" value="{{ $searchQuery }}" placeholder="🔎 Search this Samaj…"
               class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
    </form>

    {{-- Quick-nav tabs, FB-Groups style (Videos/Photos/Announcements/Events there → our own modules here) --}}
    <div class="flex items-center gap-1 px-3 border-t border-gray-100 dark:border-gray-700 overflow-x-auto">
        @php
            $_tabs = collect([
                ['key' => 'wall', 'label' => 'Wall', 'show' => true, 'count' => null],
                ['key' => 'members', 'label' => 'Members', 'show' => true, 'count' => $memberDirectory->count()],
                ['key' => 'qna', 'label' => 'Q&A', 'show' => $samaj->module_qna, 'count' => $samajQuestions->count()],
                ['key' => 'articles', 'label' => 'Articles', 'show' => $samaj->module_articles, 'count' => $samajArticles->count()],
                ['key' => 'events', 'label' => 'Events', 'show' => $samaj->module_events, 'count' => $samajEvents->count()],
                ['key' => 'aid', 'label' => 'Help', 'show' => $samaj->module_aid, 'count' => $aidPosts->count()],
                ['key' => 'resources', 'label' => 'Resources', 'show' => $samaj->module_resources, 'count' => $samajResources->count()],
                ['key' => 'chapters', 'label' => 'Chapters', 'show' => $samaj->module_chapters, 'count' => $samajChapters->count()],
                ['key' => 'timeline', 'label' => 'Timeline', 'show' => $samaj->module_timeline, 'count' => $timelineEntries->count()],
                ['key' => 'proposals', 'label' => 'Proposals', 'show' => $samaj->module_proposals, 'count' => $proposals->where('status', 'open')->count()],
                ['key' => 'pending', 'label' => 'Pending', 'show' => ($isAdminOrMod && ($pendingPosts->isNotEmpty() || $pendingMembers->isNotEmpty() || $pendingResources->isNotEmpty())) || (!$isAdminOrMod && $pendingPosts->isNotEmpty()), 'count' => $pendingPosts->count() + $pendingMembers->count() + $pendingResources->count()],
                ['key' => 'search', 'label' => 'Search results', 'show' => $searchQuery !== '', 'count' => $searchResults->count()],
            ])->filter(fn ($t) => $t['show']);
        @endphp
        @foreach($_tabs as $t)
        <button type="button" @click="tab = '{{ $t['key'] }}'"
                :class="tab === '{{ $t['key'] }}' ? 'text-emerald-600 border-emerald-600' : 'text-gray-500 dark:text-gray-400 border-transparent hover:text-gray-700'"
                class="px-3 py-3 text-sm font-semibold border-b-2 whitespace-nowrap transition-colors">
            {{ $t['label'] }}
            @if($t['count'])
            <span class="ml-1 text-xs px-1.5 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500">{{ $t['count'] }}</span>
            @endif
        </button>
        @endforeach
    </div>
</div>

{{-- ───────────────────────── Activity stats strip ───────────────────────── --}}
@php
    $_stats = collect([
        ['icon' => '👥', 'label' => 'members', 'count' => $samaj->members_count],
        ['icon' => '📝', 'label' => 'posts', 'count' => $samaj->posts_count],
        $samaj->module_events ? ['icon' => '📅', 'label' => 'upcoming events', 'count' => $samajEvents->count()] : null,
        $samaj->module_aid ? ['icon' => '🤝', 'label' => 'open help requests', 'count' => $aidPosts->count()] : null,
        $samaj->module_resources ? ['icon' => '📌', 'label' => 'local resources', 'count' => $samajResources->count()] : null,
        $samaj->module_chapters ? ['icon' => '📍', 'label' => 'chapters', 'count' => $samajChapters->count()] : null,
    ])->filter();
@endphp
<div class="flex flex-wrap gap-2 mb-5">
    @foreach($_stats as $stat)
    <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white dark:bg-gray-800 shadow-sm text-xs text-gray-600 dark:text-gray-300">
        <span>{{ $stat['icon'] }}</span>
        <span class="font-bold text-gray-900 dark:text-white">{{ $stat['count'] }}</span>
        <span>{{ $stat['label'] }}</span>
    </div>
    @endforeach
</div>

{{-- ───────────────────────── New-member welcome checklist ───────────────────────── --}}
@if($onboardingChecklist->isNotEmpty())
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5 border border-emerald-100 dark:border-emerald-900/40">
    <p class="text-xs font-bold text-emerald-600 uppercase tracking-wide mb-3">👋 Getting started in {{ $samaj->name }}</p>
    <div class="space-y-2">
        @foreach($onboardingChecklist as $step)
        <div class="flex items-center gap-2 text-sm {{ $step['done'] ? 'text-gray-400 line-through' : 'text-gray-700 dark:text-gray-300' }}">
            <span>{{ $step['done'] ? '✅' : '⬜' }}</span>
            <span>{{ $step['label'] }}</span>
        </div>
        @endforeach
    </div>
</div>
@endif

@if(session('success'))
<div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('error') }}</div>
@endif

{{-- ───────────────────────── Wall ───────────────────────── --}}
<div x-show="tab === 'wall'">

@php
    // A Mission/Goals under this length reads as a placeholder ("Connecting", "To come
    // along") rather than something a prospective member or visitor can act on.
    $_thin = fn (?string $v) => trim((string) $v) === '' || mb_strlen(trim($v)) < 20;
@endphp

@if($isAdminOrMod && ($_thin($samaj->mission) || $_thin($samaj->goals)))
<div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 text-amber-700 dark:text-amber-400 rounded-xl px-4 py-3 text-sm mb-5 flex items-center justify-between gap-3">
    <span>📝 Your Mission or Goals looks thin — it's often the first thing someone checks before joining or asking to join.</span>
    <a href="/samaj/{{ $samaj->slug }}/settings" class="font-semibold whitespace-nowrap hover:underline">Fill it in →</a>
</div>
@endif

@if($samaj->mission || $samaj->goals || $samaj->rules || $mostHelpful->isNotEmpty())
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <p class="text-xs font-bold text-gray-400 uppercase tracking-wide mb-2">About {{ $samaj->name }}</p>
    @if($samaj->mission)<p class="text-sm text-gray-700 dark:text-gray-300"><strong>Mission:</strong> {{ $samaj->mission }}</p>@endif
    @if($samaj->goals)<p class="text-sm text-gray-700 dark:text-gray-300 mt-1"><strong>Goals:</strong> {{ $samaj->goals }}</p>@endif
    @if($samaj->rules)
    <details class="mt-2">
        <summary class="text-xs font-semibold text-gray-500 cursor-pointer">Rules</summary>
        <p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $samaj->rules }}</p>
    </details>
    @endif
    @if($mostHelpful->isNotEmpty())
    <div class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-700">
        <p class="text-xs font-bold text-gray-400 uppercase tracking-wide mb-2">🌟 Most helpful this month</p>
        <div class="flex flex-wrap gap-3">
            @foreach($mostHelpful as $row)
            <a href="/profile/{{ $row['user']->username }}" class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-300 hover:underline">
                <span class="font-semibold">{{ $row['user']->name }}</span>
                <span class="text-xs text-gray-400">{{ $row['count'] }} {{ \Illuminate\Support\Str::plural('time', $row['count']) }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endif

@auth
@if($canPost)
@php
    $_privacyBadge = ['public' => '🌐 Public Samaj', 'closed' => '🔒 Closed Samaj', 'secret' => '🔐 Secret Samaj'][$samaj->privacy] ?? ucfirst($samaj->privacy);
@endphp
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5" x-data="{ composing: false, postType: 'post' }">
    <button type="button" @click="composing = true; postType = 'post'; $nextTick(() => $refs.samajComposerBody && $refs.samajComposerBody.focus())"
            class="w-full text-left px-4 py-2.5 rounded-full bg-gray-100 dark:bg-gray-700 text-sm text-gray-400">
        Write something to {{ $samaj->name }}…
    </button>

    {{-- A pop-up rather than an inline expand, so the post-type picker and privacy
         badge have room — mirrors Facebook's composer screen, adapted: one Samaj's
         privacy only (no cross-posting to multiple groups, since a post here always
         belongs to exactly one Samaj), and no "post anonymously" toggle (Samaj posts
         have no anonymous option today — a real schema question, not decided here). --}}
    <div x-show="composing" x-cloak
         class="fixed inset-0 z-50 flex items-start sm:items-center justify-center bg-black/40 p-0 sm:p-4"
         @keydown.escape.window="composing = false">
        <div @click.outside="composing = false" class="bg-white dark:bg-gray-800 w-full sm:max-w-lg sm:rounded-2xl shadow-xl h-full sm:h-auto sm:max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 dark:border-gray-700">
                <h2 class="font-bold text-gray-900 dark:text-white">Write something</h2>
                <button type="button" @click="composing = false" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
            </div>

            <div class="p-5">
                <p class="text-xs font-semibold text-gray-400 mb-2">To</p>
                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">{{ $_privacyBadge }} · {{ $samaj->name }}</span>

                <p class="text-xs font-semibold text-gray-400 mt-4 mb-2">Post type</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="postType = 'post'" :class="postType === 'post' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">📝 Post</button>
                    @if($samaj->module_qna)
                    <button type="button" @click="postType = 'question'" :class="postType === 'question' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">❓ Question</button>
                    @endif
                    @if($samaj->module_articles)
                    <button type="button" @click="postType = 'article'" :class="postType === 'article' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">📰 Article</button>
                    @endif
                    @if($samaj->module_events)
                    <button type="button" @click="postType = 'event'" :class="postType === 'event' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">📅 Event</button>
                    @endif
                    @if($samaj->module_aid)
                    <button type="button" @click="postType = 'aid'" :class="postType === 'aid' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">🤝 Offer/ask for help</button>
                    @endif
                    @if($samaj->module_resources)
                    <button type="button" @click="postType = 'resource'" :class="postType === 'resource' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">📇 Resource</button>
                    @endif
                    @if($samaj->module_chapters)
                    <button type="button" @click="postType = 'chapter'" :class="postType === 'chapter' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">📍 Local chapter</button>
                    @endif
                    @if($samaj->module_proposals)
                    <button type="button" @click="postType = 'proposal'" :class="postType === 'proposal' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">🗳️ Proposal</button>
                    @endif
                    @if($isAdminOrMod && $samaj->module_timeline)
                    <button type="button" @click="postType = 'timeline'" :class="postType === 'timeline' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 ring-1 ring-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'" class="px-3 py-1.5 rounded-full text-xs font-semibold">🕓 Timeline</button>
                    @endif
                </div>

                {{-- Post: composed right here. Every other type reuses its own existing
                     create flow (page or tab) rather than a second backend path. --}}
                <form x-show="postType === 'post'" method="POST" action="/samaj/{{ $samaj->slug }}/posts" @submit="composing = false" class="mt-4">
                    @csrf
                    <textarea x-ref="samajComposerBody" name="body" rows="5" maxlength="5000" required placeholder="Share something with {{ $samaj->name }}…"
                              class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none">{{ old('body') }}</textarea>
                    @error('body')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    <div class="flex justify-end gap-2 mt-3">
                        <button type="button" @click="composing = false" class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700">Cancel</button>
                        <button class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Post</button>
                    </div>
                </form>

                @if($samaj->module_qna)
                <div x-show="postType === 'question'" class="mt-4 text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">Questions get their own page, with answers and voting.</p>
                    <a href="/ask-question?samaj={{ $samaj->slug }}" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Continue to Ask a question →</a>
                </div>
                @endif
                @if($samaj->module_articles)
                <div x-show="postType === 'article'" class="mt-4 text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">Articles get a title, cover image, and a full editor.</p>
                    <a href="/posts/create?samaj={{ $samaj->slug }}" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Continue to Write an article →</a>
                </div>
                @endif
                @if($samaj->module_events)
                <div x-show="postType === 'event'" class="mt-4 text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">Events get a date, location, and RSVPs.</p>
                    <a href="/events/create?samaj={{ $samaj->slug }}" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Continue to Host an event →</a>
                </div>
                @endif
                @if($samaj->module_aid)
                <div x-show="postType === 'aid'" class="mt-4 text-center py-4">
                    <button type="button" @click="tab = 'aid'; composing = false" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Go to the Help tab →</button>
                </div>
                @endif
                @if($samaj->module_resources)
                <div x-show="postType === 'resource'" class="mt-4 text-center py-4">
                    <button type="button" @click="tab = 'resources'; composing = false" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Go to the Resources tab →</button>
                </div>
                @endif
                @if($samaj->module_chapters)
                <div x-show="postType === 'chapter'" class="mt-4 text-center py-4">
                    <button type="button" @click="tab = 'chapters'; composing = false" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Go to the Chapters tab →</button>
                </div>
                @endif
                @if($samaj->module_proposals)
                <div x-show="postType === 'proposal'" class="mt-4 text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">Propose something for members to vote on.</p>
                    <button type="button" @click="tab = 'proposals'; composing = false" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Go to the Proposals tab →</button>
                </div>
                @endif
                @if($isAdminOrMod && $samaj->module_timeline)
                <div x-show="postType === 'timeline'" class="mt-4 text-center py-4">
                    <button type="button" @click="tab = 'timeline'; composing = false" class="inline-block px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Go to the Timeline tab →</button>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endif
@endauth

<div class="flex items-center justify-end gap-1 mb-3 text-xs">
    <span class="text-gray-400 mr-1">Sort:</span>
    <a href="?sort=newest" class="px-2.5 py-1 rounded-full font-semibold {{ $sort === 'newest' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600' : 'text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700' }}">Newest</a>
    <a href="?sort=relevant" class="px-2.5 py-1 rounded-full font-semibold {{ $sort === 'relevant' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600' : 'text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700' }}">Most relevant</a>
</div>

<div class="space-y-4">
    @forelse($posts as $post)
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5" id="samaj-post-{{ $post->id }}">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                @if($post->author?->avatar_url)
                <img src="{{ $post->author->avatar_url }}" class="w-8 h-8 rounded-full object-cover">
                @else
                <div class="w-8 h-8 rounded-full bg-gray-200 dark:bg-gray-700"></div>
                @endif
                <div>
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $post->author->name ?? 'Unknown' }}</p>
                    <p class="text-xs text-gray-400">{{ $post->created_at->diffForHumans() }} · 🌐</p>
                </div>
            </div>

            @auth
            <div class="relative" x-data="{ open: false }">
                <button @click="open = !open" type="button" class="w-7 h-7 flex items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Post options">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
                </button>
                <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-1 w-44 max-w-[calc(100vw-2rem)] bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1.5 z-10 text-sm">
                    <button type="button" onclick="runSamajFactCheck({{ $post->id }})" class="w-full text-left px-3 py-1.5 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">🔎 Check with AI</button>
                    @if($post->user_id !== auth()->id())
                    <button type="button" onclick="submitSamajReport('samaj_post', {{ $post->id }})" class="w-full text-left px-3 py-1.5 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">🚩 Report post</button>
                    @endif
                </div>
            </div>
            @endauth
        </div>
        <p class="text-sm text-gray-700 dark:text-gray-300 mt-3 whitespace-pre-line">{{ $post->body }}</p>

        <div class="fact-check-banner mt-3"></div>

        <div class="flex items-center gap-4 mt-3 text-xs text-gray-400">
            @auth
            <button onclick="toggleLike({{ $post->id }}, this)" data-liked="{{ $post->isLikedBy(auth()->user()) ? '1' : '0' }}"
                    class="flex items-center gap-1 hover:text-emerald-600 {{ $post->isLikedBy(auth()->user()) ? 'text-emerald-600 font-semibold' : '' }}">
                👍 <span class="like-count">{{ $post->likes_count }}</span>
            </button>
            @else
            <span>👍 {{ $post->likes_count }}</span>
            @endauth
            <span>💬 {{ $post->comments_count }}</span>

            @if($post->user_id === auth()->id() || $isAdminOrMod)
            <form method="POST" action="/samaj/{{ $samaj->slug }}/posts/{{ $post->id }}" onsubmit="return confirm('Delete this post?')">
                @csrf @method('DELETE')
                <button class="text-red-400 hover:underline">Delete</button>
            </form>
            @endif
        </div>

        @auth
        @if($canPost)
        <form method="POST" action="/samaj-posts/{{ $post->id }}/comments" class="mt-3 flex gap-2">
            @csrf
            <input type="text" name="body" maxlength="2000" required placeholder="Write a comment…"
                   class="flex-1 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400">
            <button class="text-xs font-semibold text-emerald-600">Reply</button>
        </form>
        @endif
        @endauth

        @if($post->comments->isNotEmpty())
        <div class="mt-3 space-y-2 pl-2 border-l-2 border-gray-100 dark:border-gray-700">
            @foreach($post->comments as $c)
            <p class="text-xs text-gray-600 dark:text-gray-400"><span class="font-semibold text-gray-800 dark:text-gray-200">{{ $c->user->name ?? 'Unknown' }}</span> {{ $c->body }}</p>
            @endforeach
        </div>
        @endif
    </div>
    @empty
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-10 text-center text-gray-400 text-sm">
        No posts yet{{ $canPost ? ' — be the first to share something.' : '.' }}
    </div>
    @endforelse
</div>

<div class="mt-6">{{ $posts->links() }}</div>
</div>

{{-- ───────────────────────── Q&A ───────────────────────── --}}
@if($samaj->module_qna)
<div x-show="tab === 'qna'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Q&amp;A</h2>
        <div class="flex items-center gap-3 text-xs">
            <a href="/questions?samaj={{ $samaj->slug }}" class="text-brand-600 hover:underline">View all</a>
            @if($canPost)
            <a href="/ask-question?samaj={{ $samaj->slug }}" class="font-semibold text-brand-600 hover:underline">Ask a question</a>
            @endif
        </div>
    </div>
    <div class="space-y-3">
        @forelse($samajQuestions as $q)
        <a href="/questions/{{ $q->slug }}" class="block hover:bg-gray-50 dark:hover:bg-gray-700/30 rounded-lg px-2 py-1.5 -mx-2">
            <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $q->title }}</p>
            <p class="text-xs text-gray-400">{{ $q->user?->name ?? 'Anonymous' }} · {{ $q->answers_count }} answers · {{ $q->created_at->diffForHumans() }}</p>
        </a>
        @empty
        <p class="text-sm text-gray-400">No questions yet.</p>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Articles ───────────────────────── --}}
@if($samaj->module_articles)
<div x-show="tab === 'articles'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Articles</h2>
        <div class="flex items-center gap-3 text-xs">
            @if($canPost)
            <a href="/posts/create?samaj={{ $samaj->slug }}" class="font-semibold text-brand-600 hover:underline">Write an article</a>
            @endif
        </div>
    </div>
    <div class="space-y-3">
        @forelse($samajArticles as $article)
        <a href="/posts/{{ $article->slug }}" class="block hover:bg-gray-50 dark:hover:bg-gray-700/30 rounded-lg px-2 py-1.5 -mx-2">
            <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $article->title }}</p>
            <p class="text-xs text-gray-400">{{ $article->author?->name }} · {{ $article->published_at?->diffForHumans() }}</p>
        </a>
        @empty
        <p class="text-sm text-gray-400">No articles yet.</p>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Events ───────────────────────── --}}
@if($samaj->module_events)
<div x-show="tab === 'events'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Upcoming events</h2>
        @if($canPost)
        <a href="/events/create?samaj={{ $samaj->slug }}" class="text-xs font-semibold text-emerald-600 hover:underline">+ Host an event</a>
        @endif
    </div>

    <div class="space-y-3">
        @forelse($samajEvents as $event)
        @php($myStatus = auth()->check() ? (($event->isAttendingBy(auth()->user(), 'going')) ? 'going' : ($event->isAttendingBy(auth()->user(), 'interested') ? 'interested' : null)) : null)
        <div class="border border-gray-100 dark:border-gray-700 rounded-xl p-3">
            <a href="/events/{{ $event->slug }}" class="text-sm font-semibold text-gray-800 dark:text-gray-200 hover:underline">{{ $event->title }}</a>
            <p class="text-xs text-gray-400 mt-1">
                📅 {{ $event->starts_at->format('M j, Y · g:i A') }}
                @if($event->venue) · 📍 {{ $event->venue }} @endif
                · hosted by {{ $event->organizer->name ?? $event->organizer ?? 'Unknown' }}
            </p>
            <p class="text-xs text-gray-400 mt-1">👍 {{ $event->going_count }} going · ★ {{ $event->interested_count }} interested</p>

            @auth
            <div class="flex gap-2 mt-2">
                <form method="POST" action="/events/{{ $event->id }}/attend">
                    @csrf
                    <input type="hidden" name="status" value="going">
                    <button class="text-xs font-semibold px-2 py-1 rounded-lg {{ $myStatus === 'going' ? 'bg-emerald-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">👍 Going</button>
                </form>
                <form method="POST" action="/events/{{ $event->id }}/attend">
                    @csrf
                    <input type="hidden" name="status" value="interested">
                    <button class="text-xs font-semibold px-2 py-1 rounded-lg {{ $myStatus === 'interested' ? 'bg-amber-400 text-amber-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">★ Interested</button>
                </form>
            </div>
            @endauth
        </div>
        @empty
        <p class="text-sm text-gray-400">No upcoming events yet.</p>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Mutual aid board ───────────────────────── --}}
@if($samaj->module_aid)
<div x-show="tab === 'aid'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Offer or ask for help</h2>
    <p class="text-xs text-gray-400 mb-3">A board for this Samaj only — "I can help with X" or "I need help with Y." Responding just lets the poster know who to reach out to.</p>

    @if($canPost)
    <form method="POST" action="/samaj/{{ $samaj->slug }}/aid" class="grid sm:grid-cols-4 gap-2 mb-4">
        @csrf
        <select name="type" class="sm:col-span-1 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            <option value="need">I need help</option>
            <option value="offer">I can help</option>
        </select>
        <input type="text" name="title" required maxlength="160" placeholder="What's it about?" class="sm:col-span-3 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <textarea name="body" maxlength="2000" placeholder="Details (optional)" rows="2" class="sm:col-span-4 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs resize-none"></textarea>
        <button class="sm:col-span-4 py-2 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Post to the board</button>
    </form>
    @endif

    <div class="space-y-3">
        @forelse($aidPosts as $post)
        <div class="border border-gray-100 dark:border-gray-700 rounded-xl p-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $post->type === 'need' ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-600' : 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600' }}">
                    {{ $post->type === 'need' ? 'Needs help' : 'Can help' }}
                </span>
                <span class="text-xs text-gray-400">{{ $post->user->name ?? 'Unknown' }} · {{ $post->created_at->diffForHumans() }}</span>
            </div>
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 mt-1">{{ $post->title }}</p>
            @if($post->body)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $post->body }}</p>@endif

            @if($post->responses->isNotEmpty())
            <div class="mt-2 pl-3 border-l-2 border-gray-100 dark:border-gray-700 space-y-1">
                @foreach($post->responses as $r)
                <p class="text-xs text-gray-500">↳ <span class="font-semibold">{{ $r->user->name ?? 'Unknown' }}</span>@if($r->message) — "{{ $r->message }}"@endif</p>
                @endforeach
            </div>
            @endif

            @auth
            <div class="flex items-center gap-3 mt-2">
                @if($post->user_id !== auth()->id())
                <form method="POST" action="/samaj/{{ $samaj->slug }}/aid/{{ $post->id }}/respond" class="flex gap-2 flex-1">
                    @csrf
                    <input type="text" name="message" maxlength="300" placeholder="Optional note" class="flex-1 min-w-0 px-2 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                    <button class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white whitespace-nowrap" style="background:linear-gradient(135deg,#059669,#0d9488)">{{ $post->type === 'need' ? 'I can help' : "I'm interested" }}</button>
                </form>
                @endif
                @if($post->user_id === auth()->id() || $isAdminOrMod)
                <form method="POST" action="/samaj/{{ $samaj->slug }}/aid/{{ $post->id }}/resolve" onsubmit="return confirm('Mark this as resolved?')">
                    @csrf
                    <button class="text-xs font-semibold text-gray-400 hover:text-emerald-600 whitespace-nowrap">✓ Mark resolved</button>
                </form>
                @endif
            </div>
            @endauth
        </div>
        @empty
        <div class="text-center py-8">
            <p class="text-sm text-gray-400">Nothing posted yet.</p>
            <p class="text-xs text-gray-400 mt-1">Need a hand with paperwork, moving, or finding something in Korean? Post it above — someone in {{ $samaj->name }} may know exactly how to help.</p>
        </div>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Vouched resource directory ───────────────────────── --}}
@if($samaj->module_resources)
<div x-show="tab === 'resources'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Local resources</h2>
    <p class="text-xs text-gray-400 mb-3">Trusted, Nepali-speaking doctors, lawyers, mechanics and more — submissions are reviewed by an admin before they're listed.</p>

    @if($canPost)
    <form method="POST" action="/samaj/{{ $samaj->slug }}/resources" class="grid sm:grid-cols-4 gap-2 mb-4">
        @csrf
        <select name="category" class="sm:col-span-1 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            @foreach(\App\Domains\Samaj\Models\SamajResource::categories() as $val => $label)
            <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
        </select>
        <input type="text" name="name" required maxlength="160" placeholder="Name / business" class="sm:col-span-3 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <input type="text" name="phone" maxlength="40" placeholder="Phone (optional)" class="sm:col-span-2 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <input type="text" name="languages" maxlength="160" placeholder="Languages spoken (optional)" class="sm:col-span-2 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <input type="text" name="address" maxlength="255" placeholder="Address (optional)" class="sm:col-span-4 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <textarea name="notes" maxlength="1000" placeholder="Why do you recommend them? (optional)" rows="2" class="sm:col-span-4 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs resize-none"></textarea>
        <button class="sm:col-span-4 py-2 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Submit for review</button>
    </form>
    @endif

    <div class="space-y-3">
        @forelse($samajResources as $resource)
        <div class="border border-gray-100 dark:border-gray-700 rounded-xl p-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600">{{ \App\Domains\Samaj\Models\SamajResource::categories()[$resource->category] ?? $resource->category }}</span>
                @if($resource->vouches_count)
                <span class="text-xs text-gray-400">✓ Vouched by {{ $resource->vouches_count }}</span>
                @endif
            </div>
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 mt-1">{{ $resource->name }}</p>
            <p class="text-xs text-gray-500 mt-0.5">
                @if($resource->phone) 📞 {{ $resource->phone }} @endif
                @if($resource->languages) · 🗣️ {{ $resource->languages }} @endif
                @if($resource->address) · 📍 {{ $resource->address }} @endif
            </p>
            @if($resource->notes)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $resource->notes }}</p>@endif

            @auth
            <form method="POST" action="/samaj/{{ $samaj->slug }}/resources/{{ $resource->id }}/vouch" class="mt-2">
                @csrf
                <button class="text-xs font-semibold px-3 py-1.5 rounded-lg {{ $resource->vouchedBy(auth()->user()) ? 'bg-emerald-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">
                    {{ $resource->vouchedBy(auth()->user()) ? '✓ Vouched — undo' : "✓ I've used this" }}
                </button>
            </form>
            @endauth
        </div>
        @empty
        <div class="text-center py-8">
            <p class="text-sm text-gray-400">Nothing in the directory yet.</p>
            <p class="text-xs text-gray-400 mt-1">Know a trustworthy Nepali-speaking doctor, lawyer or mechanic? Add the first recommendation above.</p>
        </div>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Regional chapters ───────────────────────── --}}
@if($samaj->module_chapters)
<div x-show="tab === 'chapters'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Local chapters</h2>
    <p class="text-xs text-gray-400 mb-3">Find members near you for local meetups — you can be in one chapter at a time.</p>

    @if($canPost)
    @if(session('similar_chapter_name'))
    <div class="flex items-center justify-between gap-2 mb-3 px-3 py-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 text-xs text-amber-700 dark:text-amber-300">
        <span>A chapter close to "{{ old('name') }}" already exists: <strong>{{ session('similar_chapter_name') }}</strong>. Join that one, or:</span>
        <form method="POST" action="/samaj/{{ $samaj->slug }}/chapters" class="shrink-0">
            @csrf
            <input type="hidden" name="name" value="{{ old('name') }}">
            <input type="hidden" name="confirm" value="1">
            <button class="font-bold underline whitespace-nowrap">Create anyway</button>
        </form>
    </div>
    @endif
    <form method="POST" action="/samaj/{{ $samaj->slug }}/chapters" class="flex gap-2 mb-4">
        @csrf
        <input type="text" name="name" value="{{ old('name') }}" required maxlength="80" placeholder="New chapter name, e.g. Ansan" class="flex-1 min-w-0 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <button class="px-4 py-2 rounded-lg text-xs font-bold text-white whitespace-nowrap" style="background:linear-gradient(135deg,#059669,#0d9488)">+ Start chapter</button>
    </form>
    @endif

    <div class="space-y-2">
        @forelse($samajChapters as $chapter)
        @php($mine = auth()->check() && $chapter->hasMember(auth()->user()))
        <div class="flex items-center justify-between border border-gray-100 dark:border-gray-700 rounded-xl p-3">
            <div>
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">📍 {{ $chapter->name }}</p>
                <p class="text-xs text-gray-400">{{ $chapter->members_count }} {{ \Illuminate\Support\Str::plural('member', $chapter->members_count) }}</p>
            </div>
            <div class="flex items-center gap-2">
                @auth
                <form method="POST" action="/samaj/{{ $samaj->slug }}/chapters/{{ $chapter->id }}/{{ $mine ? 'leave' : 'join' }}">
                    @csrf
                    <button class="text-xs font-semibold px-3 py-1.5 rounded-lg {{ $mine ? 'bg-emerald-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">
                        {{ $mine ? '✓ Joined' : 'Join' }}
                    </button>
                </form>
                @endauth
                @if($isAdminOrMod)
                <form method="POST" action="/samaj/{{ $samaj->slug }}/chapters/{{ $chapter->id }}/delete" onsubmit="return confirm('Remove this chapter?')">
                    @csrf
                    <button class="text-xs text-gray-400 hover:text-red-500">✕</button>
                </form>
                @endif
            </div>
        </div>
        @empty
        <p class="text-sm text-gray-400">No chapters yet — start one for your city.</p>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Timeline ───────────────────────── --}}
@if($samaj->module_timeline)
<div x-show="tab === 'timeline'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Timeline</h2>

    @if($isAdminOrMod)
    <form method="POST" action="/samaj/{{ $samaj->slug }}/timeline" class="grid sm:grid-cols-4 gap-2 mb-4">
        @csrf
        <select name="type" class="sm:col-span-1 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            @foreach(['milestone' => 'Milestone', 'meeting' => 'Meeting', 'event' => 'Event', 'announcement' => 'Announcement'] as $val => $label)
            <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
        </select>
        <input type="date" name="occurred_on" required class="sm:col-span-1 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <input type="text" name="title" required maxlength="160" placeholder="Title" class="sm:col-span-2 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <textarea name="body" maxlength="5000" placeholder="What happened (optional)" rows="2" class="sm:col-span-4 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs resize-none"></textarea>
        <button class="sm:col-span-4 py-2 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Add to timeline</button>
    </form>
    @endif

    <div class="space-y-3">
        @forelse($timelineEntries as $entry)
        <div class="border-l-2 border-emerald-200 dark:border-emerald-800 pl-3">
            <p class="text-xs text-gray-400">{{ $entry->occurred_on->format('M j, Y') }} · {{ ucfirst($entry->type) }}
                @if($entry->status === 'pending')<span class="text-amber-600 font-semibold">· awaiting a second admin's approval</span>@endif
            </p>
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $entry->title }}</p>
            @if($entry->body)<p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-line">{{ $entry->body }}</p>@endif
            @if($isAdminOrMod && $entry->status === 'pending' && $entry->created_by_id !== auth()->id())
            <div class="flex gap-2 mt-1">
                <form method="POST" action="/samaj/{{ $samaj->slug }}/timeline/{{ $entry->id }}/approve">
                    @csrf
                    <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                </form>
                <form method="POST" action="/samaj/{{ $samaj->slug }}/timeline/{{ $entry->id }}/reject">
                    @csrf
                    <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                </form>
            </div>
            @endif
        </div>
        @empty
        <p class="text-sm text-gray-400">No timeline entries yet.</p>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Proposals ───────────────────────── --}}
@if($samaj->module_proposals)
<div x-show="tab === 'proposals'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Proposals</h2>

    @if($canPost)
    <form method="POST" action="/samaj/{{ $samaj->slug }}/proposals" class="space-y-2 mb-4">
        @csrf
        <input x-ref="proposalTitle" type="text" name="title" required maxlength="160" placeholder="Proposal title" class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <textarea x-ref="proposalBody" name="body" required maxlength="5000" rows="2" placeholder="What are we deciding?" class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs resize-none"></textarea>
        <div class="flex gap-2">
            <input type="datetime-local" name="voting_deadline" required class="flex-1 px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            @if($isAdminOrMod)
            <select x-ref="proposalRecurs" name="recurs" title="Remind me to make a successor to this proposal" class="px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                <option value="">Doesn't recur</option>
                <option value="weekly">Recurs weekly</option>
                <option value="monthly">Recurs monthly</option>
            </select>
            @endif
            <button class="px-4 py-2 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Open for voting</button>
        </div>
    </form>
    @endif

    <div class="space-y-3">
        @forelse($proposals as $p)
        <div class="border border-gray-100 dark:border-gray-700 rounded-xl p-3">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $p->title }}</p>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full
                    {{ $p->status === 'open' ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-600' : ($p->status === 'passed' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600' : 'bg-gray-100 dark:bg-gray-700 text-gray-500') }}">
                    {{ ucfirst($p->status) }}
                </span>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $p->body }}</p>
            <p class="text-xs text-gray-400 mt-2">
                👍 {{ $p->yes_count }} · 👎 {{ $p->no_count }} · 🤷 {{ $p->abstain_count }}
                @if($p->status === 'open') · voting closes {{ $p->voting_deadline->diffForHumans() }} @endif
                @if($p->recurs) · 🔁 recurs {{ $p->recurs }} @endif
            </p>

            @if($isAdminOrMod && $canPost)
            <button type="button" data-title="{{ $p->title }}" data-body="{{ $p->body }}" data-recurs="{{ $p->recurs }}"
                    @click="$refs.proposalTitle.value = $el.dataset.title; $refs.proposalBody.value = $el.dataset.body; if ($refs.proposalRecurs) $refs.proposalRecurs.value = $el.dataset.recurs; $refs.proposalTitle.scrollIntoView({behavior:'smooth'}); $refs.proposalTitle.focus()"
                    class="text-xs font-semibold text-gray-400 hover:text-emerald-600 mt-1">⧉ Duplicate as a new proposal</button>
            @endif

            @if($p->status === 'open' && $canPost)
                @php($myVote = $p->voteBy(auth()->user()))
                <div class="flex gap-2 mt-2">
                    @foreach(['yes' => '👍 Yes', 'no' => '👎 No', 'abstain' => '🤷 Abstain'] as $choice => $label)
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/proposals/{{ $p->id }}/vote">
                        @csrf
                        <input type="hidden" name="choice" value="{{ $choice }}">
                        <button class="text-xs font-semibold px-2 py-1 rounded-lg {{ $myVote?->choice === $choice ? 'bg-emerald-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">{{ $label }}</button>
                    </form>
                    @endforeach
                    @if($isAdminOrMod)
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/proposals/{{ $p->id }}/close" onsubmit="return confirm('Close voting now?')">
                        @csrf
                        <button class="text-xs font-semibold px-2 py-1 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">Close now</button>
                    </form>
                    @endif
                </div>
            @endif
        </div>
        @empty
        <p class="text-sm text-gray-400">No proposals yet.</p>
        @endforelse
    </div>
</div>
@endif

{{-- ───────────────────────── Pending ───────────────────────── --}}
<div x-show="tab === 'pending'" class="space-y-5">
    @if($isAdminOrMod && $pendingMembers->isNotEmpty())
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Pending join requests ({{ $pendingMembers->count() }})</h2>
        <div class="space-y-2">
            @foreach($pendingMembers as $pm)
            <div class="flex items-center justify-between">
                <span class="text-sm text-gray-700 dark:text-gray-300">{{ $pm->user->name ?? 'Unknown' }}</span>
                <div class="flex gap-2">
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/members/{{ $pm->user_id }}/approve">
                        @csrf
                        <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                    </form>
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/members/{{ $pm->user_id }}/reject">
                        @csrf
                        <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">
            {{ $isAdminOrMod ? 'Pending posts' : 'Your pending posts' }} ({{ $pendingPosts->count() }})
        </h2>
        <div class="space-y-3">
            @forelse($pendingPosts as $post)
            <div class="border border-amber-100 dark:border-amber-900/40 rounded-xl p-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $post->author->name ?? 'Unknown' }}</p>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-900/20 text-amber-600">Awaiting approval</span>
                </div>
                <p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $post->body }}</p>
                @if($isAdminOrMod)
                <div class="flex gap-2 mt-2">
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/posts/{{ $post->id }}/approve">
                        @csrf
                        <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                    </form>
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/posts/{{ $post->id }}/reject">
                        @csrf
                        <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                    </form>
                </div>
                @endif
            </div>
            @empty
            <p class="text-sm text-gray-400">Nothing waiting for approval.</p>
            @endforelse
        </div>
    </div>

    @if($isAdminOrMod && $pendingResources->isNotEmpty())
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Pending resource submissions ({{ $pendingResources->count() }})</h2>
        <div class="space-y-3">
            @foreach($pendingResources as $resource)
            <div class="border border-amber-100 dark:border-amber-900/40 rounded-xl p-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $resource->name }} <span class="text-xs font-normal text-gray-400">({{ \App\Domains\Samaj\Models\SamajResource::categories()[$resource->category] ?? $resource->category }})</span></p>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-900/20 text-amber-600">Awaiting approval</span>
                </div>
                <p class="text-xs text-gray-400 mt-1">Submitted by {{ $resource->submittedBy->name ?? 'Unknown' }}</p>
                @if($resource->notes)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $resource->notes }}</p>@endif
                <div class="flex gap-2 mt-2">
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/resources/{{ $resource->id }}/approve">
                        @csrf
                        <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                    </form>
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/resources/{{ $resource->id }}/reject">
                        @csrf
                        <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif
</div>

{{-- ───────────────────────── Members ───────────────────────── --}}
<div x-show="tab === 'members'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Members ({{ $memberDirectory->count() }})</h2>
    <div class="space-y-2">
        @foreach($memberDirectory as $m)
        <div class="flex items-center justify-between py-1.5">
            <div class="flex items-center gap-2.5 min-w-0">
                @if($m->user->avatar_url)
                <img src="{{ $m->user->avatar_url }}" class="w-8 h-8 rounded-full object-cover flex-shrink-0">
                @else
                <div class="w-8 h-8 rounded-full bg-gray-300 dark:bg-gray-600 flex items-center justify-center text-xs font-bold text-white flex-shrink-0">{{ strtoupper(substr($m->user->name ?? '?', 0, 1)) }}</div>
                @endif
                <span class="text-sm text-gray-700 dark:text-gray-300 truncate">{{ $m->user->name ?? 'Unknown' }}</span>
            </div>
            @if($m->role !== 'member')
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full flex-shrink-0 {{ $m->role === 'owner' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600' : 'bg-gray-100 dark:bg-gray-700 text-gray-500' }}">{{ ucfirst($m->role) }}</span>
            @endif
        </div>
        @endforeach
    </div>
</div>

{{-- ───────────────────────── Search results ───────────────────────── --}}
@if($searchQuery !== '')
<div x-show="tab === 'search'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Search results for "{{ $searchQuery }}" ({{ $searchResults->count() }})</h2>
    <div class="space-y-3">
        @forelse($searchResults as $r)
        <a href="{{ $r['url'] }}" class="block border border-gray-100 dark:border-gray-700 rounded-xl p-3 hover:bg-gray-50 dark:hover:bg-gray-700/50">
            <div class="flex items-center gap-2 text-xs text-gray-400 mb-1">
                <span class="font-semibold px-1.5 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700">{{ ['post' => '💬 Wall post', 'question' => '❓ Q&A', 'article' => '📝 Article'][$r['kind']] }}</span>
                @if($r['author']) · {{ $r['author'] }} @endif
            </div>
            <p class="text-sm text-gray-800 dark:text-gray-200">{{ $r['title'] }}</p>
        </a>
        @empty
        <p class="text-sm text-gray-400">No matches in this Samaj's Wall, Q&A or Articles.</p>
        @endforelse
    </div>
</div>
@endif

</div>{{-- /x-data --}}

@auth
<script>
async function toggleLike(postId, btn) {
    const res = await fetch(`/samaj-posts/${postId}/like`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
    });
    if (!res.ok) return;
    const data = await res.json();
    btn.querySelector('.like-count').textContent = data.likes_count;
    btn.classList.toggle('text-emerald-600', data.liked);
    btn.classList.toggle('font-semibold', data.liked);
}

function submitSamajReport(type, id) {
    const reasons = { spam: 'Spam', misinformation: 'Misinformation', hate_speech: 'Hate speech', violence: 'Violence', copyright: 'Copyright', other: 'Other' };
    const reason = prompt('Report reason: ' + Object.values(reasons).join(' / ') + '\n\nType one: ' + Object.keys(reasons).join(', '));
    if (!reason || !reasons[reason]) return;
    fetch('/report', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ type, id, reason }),
    }).then(r => r.json()).then(d => alert(d.message)).catch(() => alert('Could not submit the report. Try again.'));
}

async function runSamajFactCheck(postId) {
    const container = document.querySelector(`#samaj-post-${postId} .fact-check-banner`);
    container.innerHTML = '<p class="text-xs text-gray-400">Checking…</p>';
    try {
        const res = await fetch(`{{ url('/samaj/'.$samaj->slug.'/posts') }}/${postId}/fact-check`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
        });
        const data = await res.json();
        const styles = {
            clear:   'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800',
            caution: 'bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800',
            warning: 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 border-red-200 dark:border-red-800',
        };
        const icon = { clear: '✅', caution: '⚠️', warning: '🛑' }[data.verdict] ?? '⚠️';
        let flagsHtml = '';
        if (Array.isArray(data.flags) && data.flags.length) {
            flagsHtml = '<ul class="mt-1.5 list-disc list-inside space-y-0.5">' +
                data.flags.map(f => `<li><span class="font-semibold">${f.claim}</span> — ${f.concern}</li>`).join('') +
                '</ul>';
        }
        container.innerHTML = `<div class="border rounded-xl px-3 py-2 text-xs ${styles[data.verdict] ?? styles.caution}">
            <p class="font-semibold">${icon} AI reality check: ${data.summary}</p>
            ${flagsHtml}
            <p class="mt-1 text-[11px] opacity-75">Always verify visa/immigration details against an official source.</p>
        </div>`;
    } catch (e) {
        container.innerHTML = '<p class="text-xs text-red-400">Could not run the check. Try again.</p>';
    }
}
</script>
@endauth
@endsection
