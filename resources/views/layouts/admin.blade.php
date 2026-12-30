@php
    $__s      = file_exists(storage_path('app/site_settings.json'))
                  ? (json_decode(file_get_contents(storage_path('app/site_settings.json')), true) ?? [])
                  : [];
    $siteName = $__s['site_name'] ?? config('app.name', 'nkhoj');
@endphp
<!DOCTYPE html>
<html lang="en" id="html-root">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $siteName }} Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        html, body { height: 100%; overflow: hidden; }
        @media (max-width: 1023px) {
            html, body { overflow: auto; height: auto; min-height: 100%; }
            .flex.h-screen { height: auto; min-height: 100svh; }
        }

        /* ── Global transitions ──────────────────────────────── */
        body, header, .bg-white, .bg-gray-50, .bg-gray-100, main { transition: background-color .2s, color .2s; }

        /* ══════════════════════════════════════════════════════
           DARK THEME — Varient-style cool navy palette
           ══════════════════════════════════════════════════════ */

        /* Header bar in dark */
        html.dark header { background: #0f1825 !important; border-bottom-color: rgba(255,255,255,.06) !important; }

        /* Cards / Panels — cool blue-gray */
        html.dark [class~="dark:bg-gray-800"]       { background: #141f33 !important; }
        html.dark [class~="bg-white"][class~="dark:bg-gray-800"] { background: #141f33 !important; }

        /* Table/form control raised bg */
        html.dark [class~="dark:bg-gray-700"]       { background: #1d2d47 !important; }

        /* Borders — ultra-subtle in dark */
        html.dark [class~="dark:border-gray-700"]   { border-color: rgba(255,255,255,.07) !important; }
        html.dark [class~="dark:border-gray-600"]   { border-color: rgba(255,255,255,.10) !important; }

        /* Dashed dividers — like Varient */
        html.dark [class~="dark:divide-gray-700/40"] > :not([hidden]) ~ :not([hidden]) { border-color: rgba(255,255,255,.06) !important; border-style: dashed !important; }
        html.dark [class~="dark:divide-gray-700"]    > :not([hidden]) ~ :not([hidden]) { border-color: rgba(255,255,255,.07) !important; }

        /* Inline dashed border helper */
        html.dark [class~="dark:border-gray-700/60"] { border-color: rgba(255,255,255,.07) !important; border-style: dashed !important; }

        /* Row hover in dark */
        html.dark [class~="dark:hover:bg-gray-700/30"]:hover { background: rgba(255,255,255,.025) !important; }
        html.dark [class~="dark:hover:bg-gray-700/50"]:hover { background: rgba(255,255,255,.04) !important; }

        /* Chip / badge bg in dark */
        html.dark [class~="dark:bg-gray-700/50"]    { background: rgba(29,45,71,.6) !important; }

        /* Input bg in dark (inherits dark:bg-gray-700 override) */

        /* Text hierarchy in dark — cool blue-white */
        html.dark [class~="dark:text-white"]         { color: #d8e8f8 !important; }
        html.dark [class~="dark:text-gray-200"]      { color: #b8cce4 !important; }
        html.dark [class~="dark:text-gray-300"]      { color: #8aaac8 !important; }
        html.dark [class~="dark:text-gray-400"]      { color: #5a7898 !important; }
        html.dark [class~="dark:text-gray-500"]      { color: #3d5572 !important; }

        /* Accent colors pass-through (brand-600, blue-*, green-*, etc.) — keep as-is */

    </style>
    @include('admin.shell.styles')
    @stack('head')
    <script>
        // Apply dark mode before paint to avoid flash
        (function() {
            if (localStorage.getItem('adminDark') === '1') {
                document.getElementById('html-root').classList.add('dark');
            }
        })();
    </script>
</head>
<body class="bg-gray-100 dark:bg-gray-900 font-sans antialiased" style="font-family:Inter,system-ui,sans-serif"
    x-data="{
        dark: localStorage.getItem('adminDark') === '1',
        sidebarOpen: false,
        search: false,
        toggleDark() {
            this.dark = !this.dark;
            localStorage.setItem('adminDark', this.dark ? '1' : '0');
            const root = document.getElementById('html-root');
            root.classList.toggle('dark', this.dark);
            root.dispatchEvent(new Event('classChange'));
        }
    }"
    @keydown.window="if ($event.key === '/' && !search && !['INPUT','TEXTAREA'].includes($event.target.tagName) && !$event.target.isContentEditable) { $event.preventDefault(); search = true }">
<div class="flex h-screen overflow-hidden">

    {{-- ─── SIDEBAR ─────────────────────────────────────────── --}}
    {{-- Mobile backdrop --}}
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
        class="lg:hidden fixed inset-0 bg-black/50 z-40"
        x-transition:enter="transition-opacity ease-out duration-200"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-in duration-150"
        x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
    </div>

    @include('admin.shell.sidebar')
    @include('admin.shell.search')

    {{-- ─── MAIN ──────────────────────────────────────────────── --}}
    <div class="flex-1 flex flex-col min-w-0">

        {{-- Top bar --}}
        <header class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-4 sm:px-6 h-14 flex items-center justify-between flex-shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                {{-- Mobile hamburger --}}
                <button @click="sidebarOpen = !sidebarOpen"
                    class="lg:hidden w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <h1 class="text-base font-bold text-gray-900 dark:text-white truncate">@yield('title', 'Dashboard')</h1>
            </div>

            <div class="flex items-center gap-2">

                {{-- Search / command palette --}}
                <button type="button" @click="search = true"
                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    title="Search (/)">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19a8 8 0 100-16 8 8 0 000 16zm10 2l-6-6"/>
                    </svg>
                </button>

                {{-- Dark mode toggle --}}
                <button @click="toggleDark()"
                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    :title="dark ? 'Switch to Light Mode' : 'Switch to Dark Mode'">
                    <svg x-show="!dark" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
                    </svg>
                    <svg x-show="dark" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                </button>

                {{-- View site --}}
                <a href="/" target="_blank"
                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    title="View Site">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                    </svg>
                </a>

                <button type="button" onclick="document.getElementById('format-chooser').classList.remove('hidden')"
                    class="flex items-center gap-1.5 h-9 px-3 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold whitespace-nowrap">
                    <span aria-hidden="true">+</span><span>New<span class="hidden sm:inline"> post</span></span>
                </button>
            </div>
        </header>

        {{-- Content --}}
        <main class="flex-1 overflow-y-auto overflow-x-hidden p-4 sm:p-6 pb-24 lg:pb-6 bg-gray-50 dark:bg-gray-900">
            @if(session('success'))
            <div class="mb-5 p-3 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 rounded-lg text-sm">
                ✅ {{ session('success') }}
            </div>
            @endif
            @if(session('error'))
            <div class="mb-5 p-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-400 rounded-lg text-sm">
                ❌ {{ session('error') }}
            </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
{{-- ── Post Format Chooser Modal ────────────────────────── --}}
<div id="format-chooser" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 backdrop-blur-sm hidden">
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl mx-4 overflow-hidden flex flex-col max-h-[90vh]">
        <div class="flex items-center justify-between px-6 py-5 border-b border-gray-100 dark:border-gray-700 flex-shrink-0">
            <div>
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">Choose a Post Format</h2>
                <p class="text-sm text-brand-500 mt-0.5">Choose the type of content you want to create</p>
            </div>
            <button onclick="document.getElementById('format-chooser').classList.add('hidden')"
                class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 transition-colors">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-4 overflow-y-auto">
            @php
            // [key, label, icon-path, desc, url, gradient, popular]
            $formats = [
                ['article',          'Article',          'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',         'An article with images and embed videos',        '/posts/create',                       'from-blue-400 to-blue-600',     true],
                ['sorted_list',       'Sorted List',      'M4 6h16M4 10h16M4 14h16M4 18h16',                                                                                                'A list-based article',                           '/posts/create?format=sorted_list',    'from-orange-400 to-orange-600', false],
                ['table_of_contents', 'Table of Contents','M4 6h16M4 10h16M4 14h7',                                                                                                         'List of links based on headings',                '/posts/create?format=table_of_contents','from-teal-400 to-teal-600',    false],
                ['trivia_quiz',       'Trivia Quiz',      'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z','Quizzes with right and wrong answers',          '/posts/create?format=trivia_quiz',    'from-yellow-400 to-amber-500',  false],
                ['personality_quiz',  'Personality Quiz', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2','Quizzes with custom results',                   '/posts/create?format=personality_quiz','from-purple-400 to-purple-600', false],
                ['poll',              'Poll',             'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z','Get user opinions about something',             '/posts/create?format=poll',           'from-indigo-400 to-indigo-600', false],
                ['recipe',            'Recipe',           'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z','A list of ingredients and directions',           '/recipe/create',                      'from-red-400 to-rose-600',     false],
                ['event',             'Event',            'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',                                        'Scheduled events with location and map',         '/events/create',                      'from-violet-400 to-violet-600', false],
                ['question',          'Ask Question',     'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z','Post a Q&A question for community',             '/ask-question',                                 'from-emerald-400 to-emerald-600',false],
            ];
            // Filter by content settings toggles
            try {
                $_sp = storage_path('app/site_settings.json');
                $_ss = file_exists($_sp) ? (json_decode(file_get_contents($_sp), true) ?? []) : [];
            } catch (\Exception $_e) { $_ss = []; }
            $_fe = $_ss['formats_enabled'] ?? null;
            $formats = array_values(array_filter($formats, function($f) use ($_fe) {
                if ($f[0] === 'article') return true;
                if ($f[0] === 'question') return true;
                if ($_fe === null) return true;
                return !empty($_fe[$f[0]]);
            }));
            @endphp
            <div class="flex flex-col divide-y divide-gray-50 dark:divide-gray-700/60">
                @foreach($formats as [$fKey, $fLabel, $fIcon, $fDesc, $fUrl, $fGradient, $fPopular])
                <a href="{{ $fUrl }}"
                    class="flex items-center gap-4 px-3 py-3.5 rounded-xl hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors cursor-pointer group"
                    onclick="document.getElementById('format-chooser').classList.add('hidden')">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br {{ $fGradient }} shadow flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform duration-150">
                        <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $fIcon }}"/>
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $fLabel }}</p>
                            @if($fPopular)
                            <span class="text-[10px] font-bold px-1.5 py-0.5 bg-blue-100 dark:bg-blue-900/40 text-blue-600 dark:text-blue-400 rounded-full leading-none">Popular</span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-0.5 truncate">{{ $fDesc }}</p>
                    </div>
                    <svg class="w-4 h-4 text-gray-300 dark:text-gray-600 group-hover:text-gray-400 flex-shrink-0 transition-colors" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>
                @endforeach
            </div>
        </div>
    </div>
</div>

@stack('scripts')
</body>
</html>
