@php
    $__s        = app(\App\Services\SiteSettingsService::class)->get();
    $siteName      = $__s['site_name']   ?? config('app.name', 'nkhoj');
    $taglineNe     = $__s['tagline_ne']  ?? 'नेपाली समाचार';
    $taglineEn     = $__s['tagline_en']  ?? '';
    $siteDesc      = $__s['site_description'] ?? 'नेपालको अग्रणी समाचार र ब्लग प्लेटफर्म';
    $__activeTheme = $__s['active_theme'] ?? 'magazine';
    // While the cookie banner is on, analytics and ads wait for the visitor's OK (partials/cookie-consent).
    $__consent     = \App\Support\CookieConsent::forLocale(app()->getLocale(), $__s);
    $__adsenseId   = preg_match('/^ca-pub-\d{10,20}$/', (string) ($__s['adsense_id'] ?? '')) ? $__s['adsense_id'] : null;
    $__gaId        = !empty($__s['ga_id']) && ($__s['ga_enabled'] ?? true) ? $__s['ga_id'] : null;
    $showHome   = ($__s['nav_home_page_link'] ?? 'show') === 'show';
    try {
        $navItems = \App\Models\Core\NavigationItem::menu();
    } catch (\Exception $e) {
        $navItems = collect();
    }
    // Fallback: if no nav items defined yet, show categories
    try {
        $useFallback = $navItems->isEmpty();
    } catch (\Exception $e) {
        $useFallback = true;
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" id="html-root">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#6366f1">
    <link rel="apple-touch-icon" href="/app-icons/icon-192.png">
    @if(!empty($__s['favicon_url']))
    <link rel="icon" href="{{ $__s['favicon_url'] }}">
    @else
    <link rel="icon" type="image/png" sizes="192x192" href="/app-icons/icon-192.png">
    @endif
    @if($__adsenseId && !$__consent)
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $__adsenseId }}" crossorigin="anonymous"></script>
    @endif
    @php
        $__pageTitle = trim(View::yieldContent('title', $siteName));
        $__fullTitle = $__pageTitle . ($taglineEn ? ' — '.$taglineEn : ($taglineNe ? ' — '.$taglineNe : ''));
        $__desc      = strip_tags(trim(View::yieldContent('description', $siteDesc)));
        $__ogImage   = trim(View::yieldContent('og_image', $__s['og_default_image'] ?? ''));
        $__canonical = trim(View::yieldContent('canonical', url()->current()));
        $__keywords  = trim(View::yieldContent('keywords', $__s['site_keywords'] ?? ''));
        $__siteUrl   = $__s['site_url'] ?? url('/');
        $__twitterHandle = ltrim($__s['social_twitter'] ?? '', 'https://x.com/https://twitter.com/@');
        $__jsonLd    = $__s['enable_jsonld'] ?? true;
    @endphp
    {{-- $__fullTitle/$__pageTitle/$__desc/$__canonical/$__ogImage come from View::yieldContent(), which
         already ran them through e() once (either from @section('name', $value)'s own escaping, or from
         yieldContent's default-value escaping) -- a second {{ }} here would double-escape "&", "'", etc. --}}
    <title>{!! $__fullTitle !!}</title>
    <link rel="canonical" href="{!! $__canonical !!}">
    <meta name="description" content="{!! $__desc !!}">
    @if($__keywords)
    <meta name="keywords" content="{{ $__keywords }}">
    @endif
    {{-- Open Graph --}}
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{!! $__pageTitle !!}">
    <meta property="og:description" content="{!! $__desc !!}">
    <meta property="og:url" content="{!! $__canonical !!}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    @if($__ogImage)
    <meta property="og:image" content="{!! $__ogImage !!}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    @endif
    <meta property="og:locale" content="ne_NP">
    {{-- Twitter Card --}}
    <meta name="twitter:card" content="{{ $__ogImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{!! $__pageTitle !!}">
    <meta name="twitter:description" content="{!! $__desc !!}">
    @if($__ogImage)
    <meta name="twitter:image" content="{!! $__ogImage !!}">
    @endif
    @if($__twitterHandle)
    <meta name="twitter:site" content="@{{ $__twitterHandle }}">
    @endif
    {{-- JSON-LD --}}
    @if($__jsonLd)
    @yield('jsonld')
    @endif
    {{-- Webmaster verification --}}
    @if(!empty($__s['verify_google']))
    <meta name="google-site-verification" content="{{ $__s['verify_google'] }}">
    @endif
    @if(!empty($__s['verify_bing']))
    <meta name="msvalidate.01" content="{{ $__s['verify_bing'] }}">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @php
        $__brandHex = $__s['appearance']['brand_color'] ?? '#6366f1';
        // Generate shade palette from base hex
        if (! function_exists('__hexToHsl')) {
            function __hexToHsl(string $hex): array {
                $hex = ltrim($hex, '#');
                $r = hexdec(substr($hex,0,2))/255; $g = hexdec(substr($hex,2,2))/255; $b = hexdec(substr($hex,4,2))/255;
                $max = max($r,$g,$b); $min = min($r,$g,$b); $l = ($max+$min)/2;
                if ($max === $min) { $h = $s = 0; } else {
                    $d = $max-$min; $s = $l > 0.5 ? $d/(2-$max-$min) : $d/($max+$min);
                    $h = match(true) { $max===$r => ($g-$b)/$d + ($g<$b?6:0), $max===$g => ($b-$r)/$d+2, default => ($r-$g)/$d+4 };
                    $h /= 6;
                }
                return [round($h*360), round($s*100), round($l*100)];
            }
        }
        if (! function_exists('__hslToHex')) {
            function __hslToHex(int $h, int $s, int $l): string {
                $s/=100; $l/=100; $c=(1-abs(2*$l-1))*$s; $x=$c*(1-abs(fmod($h/60,2)-1)); $m=$l-$c/2;
                if ($h<60){$r=$c;$g=$x;$b=0;}elseif($h<120){$r=$x;$g=$c;$b=0;}elseif($h<180){$r=0;$g=$c;$b=$x;}
                elseif($h<240){$r=0;$g=$x;$b=$c;}elseif($h<300){$r=$x;$g=0;$b=$c;}else{$r=$c;$g=0;$b=$x;}
                return sprintf('#%02x%02x%02x',round(($r+$m)*255),round(($g+$m)*255),round(($b+$m)*255));
            }
        }
        [$__hue, $__sat, $__light] = __hexToHsl($__brandHex);
        $__brand = [
            50  => __hslToHex($__hue, max(0,$__sat-20), min(98,$__light+44)),
            100 => __hslToHex($__hue, max(0,$__sat-10), min(96,$__light+38)),
            200 => __hslToHex($__hue, $__sat,            min(92,$__light+28)),
            500 => $__brandHex,
            600 => __hslToHex($__hue, min(100,$__sat+5), max(5,$__light-8)),
            700 => __hslToHex($__hue, min(100,$__sat+8), max(5,$__light-18)),
            900 => __hslToHex($__hue, min(100,$__sat+10),max(5,$__light-32)),
        ];
        $__customCss    = $__s['appearance']['custom_css'] ?? '';
        $__beRadius     = $__s['appearance']['border_radius'] ?? '0.75rem';
        $__beFontScale  = $__s['appearance']['font_scale']    ?? '1';
    @endphp
    <style>
        :root {
            --be-radius: {{ $__beRadius }};
            --be-font-scale: {{ $__beFontScale }};
            --be-primary: {{ $__brandHex }};
            --be-primary-50:  {{ $__brand[50] }};
            --be-primary-100: {{ $__brand[100] }};
            --be-primary-500: {{ $__brand[500] }};
            --be-primary-600: {{ $__brand[600] }};
            --be-primary-700: {{ $__brand[700] }};
        }
        /* override Tailwind static colors with runtime brand vars */
        .bg-brand-500,.hover\:bg-brand-500:hover { background-color: var(--be-primary-500) !important; }
        .bg-brand-600,.hover\:bg-brand-600:hover { background-color: var(--be-primary-600) !important; }
        .bg-brand-50  { background-color: var(--be-primary-50)  !important; }
        .bg-brand-100 { background-color: var(--be-primary-100) !important; }
        .text-brand-500,.hover\:text-brand-500:hover,.group-hover\:text-brand-600 { color: var(--be-primary-500) !important; }
        .text-brand-600 { color: var(--be-primary-600) !important; }
        .border-brand-500,.hover\:border-brand-500:hover { border-color: var(--be-primary-500) !important; }
        .ring-brand-500,.focus\:ring-brand-500:focus { --tw-ring-color: var(--be-primary-500); }
        /* override rounded-* with radius var */
        .rounded-xl  { border-radius: var(--be-radius) !important; }
        .rounded-lg  { border-radius: calc(var(--be-radius) * 0.8) !important; }
        .rounded-md  { border-radius: calc(var(--be-radius) * 0.6) !important; }
        .rounded-2xl { border-radius: calc(var(--be-radius) * 1.5) !important; }
        .rounded-full { border-radius: 9999px !important; }
        /* scale body text */
        body { font-size: calc(14px * var(--be-font-scale)); }
    </style>
    @if($__customCss)
    <style id="site-custom-css">{!! $__customCss !!}</style>
    @endif
    @if($__gaId && !$__consent)
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $__gaId }}"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{{ $__gaId }}');</script>
    @endif
    <style>

        /* ── Layout theme overrides ── */
        /* The home page is three columns: menu, content, sidebar. */
        /* minimal, news, grid: no sidebar, content takes its space */
        [data-layout="minimal"] #home-sidebar,
        [data-layout="news"]    #home-sidebar,
        [data-layout="grid"]    #home-sidebar    { display: none !important; }
        @media (min-width: 1024px) {
            /* Narrow page wrappers fill the middle column instead of floating inside it. */
            .shell-main > [class*="max-w-"] { max-width: none; }
            [data-layout="minimal"] #home-layout,
            [data-layout="news"]    #home-layout,
            [data-layout="grid"]    #home-layout { grid-template-columns: 220px minmax(0, 1fr); }
        }
        /* minimal: generous whitespace, readable type */
        [data-layout="minimal"] #home-main { width: 100%; max-width: 760px; margin-inline: auto; }
        /* news: compact no-gap cards */
        [data-layout="news"] .rounded-xl { border-radius: 0 !important; }
        [data-layout="news"] #home-main  { gap: 0; }
        /* grid: 2-col post cards on wider screens */
        @media (min-width: 768px) {
            [data-layout="grid"] #posts-feed-list { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; }
        }
        /* classic: sidebar on the left of the content, after the menu */
        @media (min-width: 1024px) {
            [data-layout="classic"] #home-layout  { grid-template-columns: 220px 300px minmax(0, 1fr); }
            [data-layout="classic"] #home-sidebar { order: 1; }
            [data-layout="classic"] #home-main    { order: 2; }
            [data-layout="classic"] #home-layout > :first-child { order: 0; }
        }
    </style>
    <script>
        (function() {
            if (localStorage.getItem('siteTheme') === 'dark') {
                document.getElementById('html-root').classList.add('dark');
            }
        })();
    </script>
    @stack('head')
</head>
<body class="bg-gray-50 dark:bg-gray-950 font-sans antialiased transition-colors duration-200" data-layout="{{ $__activeTheme }}"
    x-data="{
        dark: localStorage.getItem('siteTheme') === 'dark',
        toggleDark() {
            this.dark = !this.dark;
            localStorage.setItem('siteTheme', this.dark ? 'dark' : 'light');
            document.getElementById('html-root').classList.toggle('dark', this.dark);
        },
        formatModal: false,
        mobileMenu: false,
        profileOpen: false,
        profileSheet: false,
    }">


@include('partials.site-header')
@include('partials.announcements')
@include('partials.ad-zone', ['position' => 'header'])

{{-- Impersonation banner --}}
@if(session('impersonating_admin_id'))
<div class="bg-amber-500 text-white px-4 py-2 flex items-center justify-center gap-4 text-sm font-medium z-50 sticky top-0">
    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
    <span>You are logged in as <strong>{{ auth()->user()->name }}</strong></span>
    <a href="/admin/users/stop-impersonating"
       class="bg-white/20 hover:bg-white/30 transition-colors px-3 py-1 rounded-full text-xs font-bold">
        Return to Admin
    </a>
</div>
@endif

{{-- MAIN CONTENT --}}
<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-28 lg:pb-8">
    {{-- Side bars are on by default. A view can set @section('shell', 'left') or 'off'. --}}
    @php $__shell = trim($__env->yieldContent('shell', 'both')); @endphp
    @if($__shell === 'off')
    @yield('content')
    @else
    <div class="lg:grid gap-5 items-start lg:grid-cols-[200px_minmax(0,1fr)] {{ $__shell === 'both' ? 'min-[1100px]:grid-cols-[200px_minmax(0,1fr)_280px]' : '' }}">
        <div class="hidden lg:block space-y-4">@include('shell.left')</div>
        <div class="shell-main min-w-0">@yield('content')</div>
        @if($__shell === 'both')
        <aside class="hidden min-[1100px]:block space-y-4">@include('shell.right')</aside>
        @endif
    </div>
    @endif
</main>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    @include('partials.widget-zone', ['position' => 'footer'])
    @include('partials.ad-zone', ['position' => 'footer'])
</div>

{{-- FOOTER --}}
<footer class="bg-gray-900 text-gray-400 mt-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
            <div class="col-span-1 md:col-span-2">
                <span class="text-2xl font-black text-white">{{ $siteName }}</span>
                @if($siteDesc)
                <p class="mt-2 text-sm font-nepali text-gray-400">{{ $siteDesc }}</p>
                @endif
            </div>
            <div>
                <h4 class="text-sm font-semibold text-white mb-3">Platform</h4>
                <ul class="space-y-2 text-sm">
                    <li><a href="/" class="hover:text-white transition-colors">Home</a></li>
                    <li><a href="/search" class="hover:text-white transition-colors">Search</a></li>
                    <li><a href="/register" class="hover:text-white transition-colors">Become an Author</a></li>
                    <li><a href="/about" class="hover:text-white transition-colors">About</a></li>
                    <li><a href="/contact" class="hover:text-white transition-colors">Contact</a></li>
                    <li><a href="/feed.xml" class="hover:text-white transition-colors">RSS Feed</a></li>
                </ul>
            </div>
            <div>
                <h4 class="text-sm font-semibold text-white mb-3">विभागहरू</h4>
                <ul class="space-y-2 text-sm">
                    @foreach((\App\Models\Blog\Category::limit(5)->get() ?? collect()) as $cat)
                    <li><a href="/category/{{ $cat->slug }}" class="hover:text-white transition-colors font-nepali">{{ $cat->name_ne ?? $cat->name_en }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>
        <div class="mt-8 pt-8 border-t border-gray-800">
            <div class="flex flex-col md:flex-row items-center justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">Newsletter सब्स्क्राइब गर्नुहोस्</p>
                    <p class="text-xs text-gray-500">ताजा समाचार र लेखहरू सिधै इमेलमा पाउनुहोस्।</p>
                </div>
                <form action="/newsletter/subscribe" method="POST" class="flex gap-2">
                    @csrf
                    <input type="email" name="email" placeholder="your@email.com" required
                        class="px-4 py-2 rounded-lg bg-gray-800 border border-gray-700 text-white text-sm placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-brand-500 w-56">
                    <button class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors whitespace-nowrap">Subscribe</button>
                </form>
            </div>
            <div class="mt-6 text-xs text-center text-gray-600">
                © {{ date('Y') }} {{ $siteName }}.
            </div>
        </div>
    </div>
</footer>

{{-- ═══════════════════════════════════════════════════════
     MOBILE BOTTOM TAB BAR
═══════════════════════════════════════════════════════ --}}
@php
    // Cached (see NavigationController::mobileNavItems()) instead of reading and
    // json_decode-ing site_settings.json on every page load, on every visitor.
    $mobileNavCfg  = \App\Domains\Pages\Http\Controllers\NavigationController::mobileNavItems();
    $mobileIconSvg = \App\Domains\Pages\Http\Controllers\NavigationController::$mobileNavIcons;
@endphp
<nav class="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-gray-900/95 backdrop-blur border-t border-gray-100 dark:border-gray-800 flex items-end"
    style="padding-bottom: env(safe-area-inset-bottom, 4px)">

    @foreach($mobileNavCfg as $slotIdx => $navSlot)
    @php
        $slotUrl      = $navSlot['url']   ?? '/';
        $slotLabel    = $navSlot['label'] ?? '';
        $slotIcon     = $navSlot['icon']  ?? 'home';
        $isCenter     = $slotIdx === 2;
        $iconSvgPath  = $mobileIconSvg[$slotIcon] ?? ($mobileIconSvg['home'] ?? '');
        $cleanPath    = ltrim(parse_url($slotUrl, PHP_URL_PATH) ?? '/', '/');
        $isActive     = $cleanPath === ''
                            ? request()->is('/')
                            : request()->is($cleanPath) || request()->is($cleanPath . '/*');
        $isProfileSlot = str_starts_with($slotUrl, '/profile');
        $isNotifSlot   = $slotUrl === '/notifications';
    @endphp

    @if($isCenter)
    {{-- Center: elevated circular button --}}
    <div class="flex-1 flex flex-col items-center justify-end pb-1 min-w-0 -mt-4">
        @if($slotUrl === '/write')
        @auth
        <button @click="formatModal = true"
            class="rounded-full bg-brand-600 hover:bg-brand-700 active:scale-95 flex items-center justify-center shadow-lg shadow-brand-500/30 transition-all"
            style="width:52px;height:52px" title="{{ $slotLabel }}">
            <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                {!! $iconSvgPath !!}
            </svg>
        </button>
        @else
        <a data-prefetch href="/register"
            class="rounded-full bg-brand-600 hover:bg-brand-700 active:scale-95 flex items-center justify-center shadow-lg shadow-brand-500/30 transition-all"
            style="width:52px;height:52px" title="{{ $slotLabel }}">
            <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                {!! $iconSvgPath !!}
            </svg>
        </a>
        @endauth
        @else
        <a data-prefetch href="{{ $slotUrl }}"
            class="rounded-full bg-brand-600 hover:bg-brand-700 active:scale-95 flex items-center justify-center shadow-lg shadow-brand-500/30 transition-all"
            style="width:52px;height:52px" title="{{ $slotLabel }}">
            <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                {!! $iconSvgPath !!}
            </svg>
        </a>
        @endif
        <span class="text-[10px] font-semibold text-gray-400 dark:text-gray-500 mt-0.5">{{ $slotLabel }}</span>
    </div>

    @elseif($isNotifSlot && auth()->check())
    {{-- Notifications slot with unread badge --}}
    <a data-prefetch href="{{ $slotUrl }}" class="flex-1 flex flex-col items-center gap-0.5 pt-2 pb-1 min-w-0 group"
        x-data="{ cnt: 0 }" x-init="fetch('/notifications/count').then(r=>r.json()).then(d=>cnt=d.count).catch(()=>{})">
        <div class="w-6 h-6 flex items-center justify-center relative">
            <svg class="w-6 h-6 transition-colors {{ $isActive ? 'text-brand-600' : 'text-gray-400 dark:text-gray-500 group-active:text-brand-500' }}"
                fill="{{ $isActive ? 'currentColor' : 'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                {!! $iconSvgPath !!}
            </svg>
            <span x-show="cnt > 0" x-text="cnt > 9 ? '9+' : cnt"
                class="absolute -top-1 -right-1.5 bg-red-500 text-white text-[8px] rounded-full min-w-[14px] h-3.5 flex items-center justify-center px-0.5 font-bold leading-none"></span>
        </div>
        <span class="text-[10px] font-semibold {{ $isActive ? 'text-brand-600' : 'text-gray-400 dark:text-gray-500' }}">{{ $slotLabel }}</span>
        @if($isActive)<span class="w-1 h-1 rounded-full bg-brand-500 mt-0.5 -mb-0.5"></span>@endif
    </a>

    @elseif($isProfileSlot && auth()->check())
    {{-- Profile slot: opens a compact profile sheet (avatar, admin-editable items, sign out)
         instead of jumping straight to the profile page or the full hamburger menu --}}
    <button @click="profileSheet = true"
        class="flex-1 flex flex-col items-center gap-0.5 pt-2 pb-1 min-w-0 group">
        <div class="w-6 h-6 flex items-center justify-center">
            @if(auth()->user()->avatar_url ?? false)
            <img src="{{ auth()->user()->avatar_url }}" class="w-6 h-6 rounded-full object-cover ring-2 {{ $isActive ? 'ring-brand-500' : 'ring-transparent' }}">
            @else
            <div class="w-6 h-6 rounded-full flex items-center justify-center text-[10px] font-black text-white ring-2 {{ $isActive ? 'ring-brand-500' : 'ring-transparent' }} transition-all"
                style="background:hsl({{ crc32(auth()->user()->name) % 360 }},60%,55%)">
                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
            </div>
            @endif
        </div>
        <span class="text-[10px] font-semibold {{ $isActive ? 'text-brand-600' : 'text-gray-400 dark:text-gray-500' }}">{{ $slotLabel }}</span>
        @if($isActive)<span class="w-1 h-1 rounded-full bg-brand-500 mt-0.5 -mb-0.5"></span>@endif
    </button>

    @else
    {{-- Generic slot --}}
    <a data-prefetch href="{{ $slotUrl }}" class="flex-1 flex flex-col items-center gap-0.5 pt-2 pb-1 min-w-0 group">
        <div class="w-6 h-6 flex items-center justify-center">
            <svg class="w-6 h-6 transition-colors {{ $isActive ? 'text-brand-600' : 'text-gray-400 dark:text-gray-500 group-active:text-brand-500' }}"
                fill="{{ $isActive ? 'currentColor' : 'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                {!! $iconSvgPath !!}
            </svg>
        </div>
        <span class="text-[10px] font-semibold {{ $isActive ? 'text-brand-600' : 'text-gray-400 dark:text-gray-500' }}">{{ $slotLabel }}</span>
        @if($isActive)<span class="w-1 h-1 rounded-full bg-brand-500 mt-0.5 -mb-0.5"></span>@endif
    </a>
    @endif

    @endforeach

</nav>

@include('components.session-warning')
@auth @include('partials.push-signout') @endauth

@stack('scripts')

{{-- Fetch a bottom-menu page as soon as it is touched, and show that the tap registered --}}
<div id="nav-progress" hidden class="fixed top-0 left-0 right-0 h-1 bg-brand-500 animate-pulse z-50"></div>
<script type="speculationrules">
{"prefetch": [{"where": {"and": [{"selector_matches": "a[data-prefetch]"}, {"not": {"href_matches": "/notifications*"}}]}, "eagerness": "moderate"}]}
</script>
<script>
document.addEventListener('click', e => {
    const link = e.target.closest('a[data-prefetch]');
    if (link && !e.defaultPrevented && !e.ctrlKey && !e.metaKey) document.getElementById('nav-progress').hidden = false;
});
window.addEventListener('pageshow', () => document.getElementById('nav-progress').hidden = true);
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
</script>
@if(app(\App\Services\Hashtags::class)->settings()['card'])
@include('hashtags._card')
@endif
@if($__consent)
@include('partials.cookie-consent', ['consent' => $__consent, 'gaId' => $__gaId, 'adsenseId' => $__adsenseId])
@endif
</body>
</html>
