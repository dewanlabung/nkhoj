@php
    // Admin side bar. Add a new module's admin pages here: [label, icon, url] or [label, icon, [[label, url], ...]].
    $menu = [
        'System' => [
            ['Dashboard', 'gauge', '/admin'],
            ['Analytics', 'chart', [['Overview', '/admin/analytics'], ['Search terms', '/admin/search-analytics']]],
            ['Settings', 'gear', [
                ['General', '/admin/settings'], ['Content', '/admin/content-settings'],
                ['Localization', '/admin/localized-settings'], ['Sign-in', '/admin/auth-settings'], ['Email', '/admin/email-settings'],
                ['Notifications', '/admin/notifications-settings'],
                ['Accounts', '/admin/accounts-settings'],
                ['Chat', '/admin/chat-settings'],
                ['SEO', '/admin/seo'], ['Google News', '/admin/google-news'],
                ['Security', '/admin/security'], ['Storage', '/admin/storage'], ['Cache', '/admin/cache'], ['Queue', '/admin/queue-settings'],
            ]],
            ['Design', 'brush', [['Appearance', '/admin/appearance'], ['Homepage', '/admin/homepage'], ['Blog Layout', '/admin/blog-layout'], ['Questions Layout', '/admin/questions-layout'], ['Navigation', '/admin/navigation'], ['Widgets', '/admin/widgets']]],
            ['Themes', 'monitor', '/admin/themes'],
            ['Languages', 'globe', '/admin/languages'],
        ],
        'Users' => [
            ['Users', 'user', [['All users', '/admin/users'], ['Add user', '/admin/users/create']]],
            ['Roles & Permissions', 'key', '/admin/roles'],
            ['Badges', 'badge', [['All badges', '/admin/badges'], ['Requests', '/admin/badges/requests'], ['Members', '/admin/badges/members'], ['History', '/admin/badges/history'], ['Settings', '/admin/badges/settings']]],
        ],
        'Customization' => [
            ['Reactions', 'smile', '/admin/reactions'],
            ['Custom Fields', 'puzzle', '/admin/custom-fields'],
        ],
        'Modules' => [
            ['Posts', 'file', [['All posts', '/admin/posts'], ['Pending', '/admin/posts?status=draft'], ['Scheduled', '/admin/posts?status=scheduled'], ['Archived', '/admin/posts?status=archived']]],
            ['Events', 'calendar', [['All events', '/admin/events'], ['Categories', '/admin/event-categories']]],
            ['Recipes', 'bowl', [['All recipes', '/admin/recipes'], ['Categories', '/admin/recipe-categories']]],
            ['Questions', 'help', '/admin/questions'],
            ['Topics', 'list', [['All topics', '/admin/topics'], ['No topic', '/admin/topics/no-topic'], ['Rules', '/admin/topics/rules'], ['Activity', '/admin/topics/activity'], ['Settings', '/admin/topics/settings'], ['How it works', '/admin/topics/how-it-works']]],
            ['Tags', 'tag', '/admin/tags'],
            ['Hashtags', 'hash', [['Overview', '/admin/hashtags'], ['Settings', '/admin/hashtags/settings']]],
            ['Polls', 'poll', '/admin/polls'],
            ['Stories', 'story', '/admin/stories'],
            ['Pages', 'flag', [['All pages', '/admin/social-pages'], ['Verifications', '/admin/social-pages?status=pending_verification'], ['Categories', '/admin/page-categories']]],
            ['Static pages', 'doc', '/admin/pages'],
            ['Media library', 'image', '/admin/media'],
            ['Government sources', 'rss', '/admin/gov-sources'],
            ['AI content', 'spark', '/admin/ai-content'],
        ],
        'Money' => [
            ['Memberships', 'wallet', '/admin/memberships'],
            ['Ads', 'target', '/admin/ads'],
        ],
        'Moderation' => [
            ['Comments', 'chat', '/admin/comments', 'comments'],
            ['Reports', 'alert', '/admin/reports'],
            ['Spam Control', 'shield', '/admin/spam-control'],
            ['AI Spam Guard', 'shieldcheck', [['Overview', '/admin/spam-guard'], ['Checks', '/admin/spam-guard/checks'], ['Campaigns', '/admin/spam-guard/campaigns'], ['Training', '/admin/spam-guard/training'], ['Settings', '/admin/spam-guard/settings'], ['How it works', '/admin/spam-guard/how-it-works']]],
            ['Contact messages', 'mail', '/admin/contacts', 'contacts'],
            ['Support Center', 'life', '/admin/support'],
        ],
        'Reach' => [
            ['Announcements', 'alert', [['All announcements', '/admin/announcements'], ['Add new', '/admin/announcements/create'], ['Settings', '/admin/announcements/settings']]],
            ['Push alerts', 'alert', '/admin/push'],
            ['Points & referrals', 'wallet', '/admin/rewards'],
            ['Newsletter', 'send', [['Send', '/admin/newsletter/campaigns'], ['Subscribers & templates', '/admin/newsletter']]],
        ],
        'Tools' => [
            ['Search Index', 'search', '/admin/search-index'],
            ['Cronjob', 'clock', '/admin/tools/cronjob'],
            ['Database backup', 'database', '/admin/backup'],
            ['Deploy', 'upload', '/admin/deploy'],
            ['System logs', 'clock', '/admin/logs'],
            ['Error logs', 'bug', '/admin/error-logs'],
        ],
    ];

    $icons = [
        'gauge' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0-8.5l3.5-3.5M12 14a1.5 1.5 0 100-3 1.5 1.5 0 000 3z',
        'chart' => 'M4 4v16h16M8 16v-4m4 4V8m4 8v-6',
        'gear' => 'M12 15a3 3 0 100-6 3 3 0 000 6zM10.3 4.3c.4-1.7 3-1.7 3.4 0a1.7 1.7 0 002.6 1c1.5-.9 3.3.9 2.4 2.4a1.7 1.7 0 001 2.6c1.7.4 1.7 3 0 3.4a1.7 1.7 0 00-1 2.6c.9 1.5-.9 3.3-2.4 2.4a1.7 1.7 0 00-2.6 1c-.4 1.7-3 1.7-3.4 0a1.7 1.7 0 00-2.6-1c-1.5.9-3.3-.9-2.4-2.4a1.7 1.7 0 00-1-2.6c-1.7-.4-1.7-3 0-3.4a1.7 1.7 0 001-2.6c-.9-1.5.9-3.3 2.4-2.4 1 .6 2.3 0 2.6-1z',
        'brush' => 'M14 4l6 6-8 8-6-6 8-8zM6 12l-2 8 8-2',
        'monitor' => 'M4 5h16v11H4zM9 20h6m-3-4v4',
        'globe' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM3 12h18M12 3c3 3 3 15 0 18-3-3-3-15 0-18z',
        'user' => 'M12 11a4 4 0 100-8 4 4 0 000 8zM5 21v-1a6 6 0 016-6h2a6 6 0 016 6v1',
        'key' => 'M15 3a6 6 0 11-5.7 7.9L3 17.2V21h4v-2h2v-2h2l2.1-2.3M16 8h.01',
        'badge' => 'M12 14a6 6 0 100-12 6 6 0 000 12zm-3.5-1.2L7 22l5-3 5 3-1.5-9.2',
        'file' => 'M6 3h8l5 5v13H6zM14 3v5h5M9 13h6m-6 4h6',
        'list' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
        'tag' => 'M3 12V4a1 1 0 011-1h8l9 9-9 9-9-9zM8 8h.01',
        'hash' => 'M9 4L7 20M17 4l-2 16M5 9h15M4 15h15',
        'poll' => 'M6 20v-6m6 6V4m6 16v-9',
        'story' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0-4a5 5 0 100-10 5 5 0 000 10z',
        'flag' => 'M5 21V4m0 0h13l-2.5 4L18 12H5',
        'doc' => 'M6 3h12v18H6zM9 8h6m-6 4h6m-6 4h3',
        'image' => 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15 9h.01',
        'rss' => 'M5 11a8 8 0 018 8M5 5a14 14 0 0114 14M6 18h.01',
        'spark' => 'M12 3l2 6 6 2-6 2-2 8-2-8-6-2 6-2z',
        'wallet' => 'M4 6h14v3M4 6v12h16V9H5a1 1 0 01-1-1V6zm12 8h.01',
        'target' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0-4a5 5 0 100-10 5 5 0 000 10zm0-4a1 1 0 100-2 1 1 0 000 2z',
        'search' => 'M11 19a8 8 0 100-16 8 8 0 000 16zm10 2l-6-6',
        'chat' => 'M4 5h16v11H9l-5 4zM8 9h8m-8 3h5',
        'alert' => 'M12 4l9 16H3zM12 10v4m0 3h.01',
        'shield' => 'M12 3l8 3v6c0 5-3.500 8-8 9-4.500-1-8-4-8-9V6z',
        'shieldcheck' => 'M12 3l8 3v6c0 5-3.500 8-8 9-4.500-1-8-4-8-9V6zM8.500 12l2.500 2.500 4.500-5',
        'mail' => 'M4 6h16v12H4zM4 7l8 6 8-6',
        'life' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0-5a4 4 0 100-8 4 4 0 000 8zM5.600 5.600L9.200 9.200m5.600 5.600l3.600 3.600m0-12.800l-3.600 3.600M9.200 14.800l-3.600 3.600',
        'send' => 'M21 3L3 10l7 3 3 7zM10 13l11-10',
        'database' => 'M12 8c4.400 0 8-1.100 8-2.500S16.400 3 12 3 4 4.100 4 5.500 7.600 8 12 8zM4 5.500v13C4 19.900 7.600 21 12 21s8-1.100 8-2.500v-13M4 12c0 1.400 3.600 2.500 8 2.500s8-1.100 8-2.500',
        'upload' => 'M12 16V4m0 0L8 8m4-4l4 4M4 17v3h16v-3',
        'clock' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0-14v5l3 2',
        'bug' => 'M9 9V7a3 3 0 016 0v2M8 9h8v6a4 4 0 01-8 0zM4 12h4m8 0h4M5 19l3-2m11 2l-3-2M5 6l3 3m11-3l-3 3',
        'smile' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM8 14s1.500 2 4 2 4-2 4-2M9 9h.01M15 9h.01',
        'puzzle' => 'M12 3v3a2 2 0 002 2h1a2 2 0 012 2v2h-3a2 2 0 100 4h3v2a2 2 0 01-2 2h-2v-3a2 2 0 10-4 0v3H7a2 2 0 01-2-2v-2a2 2 0 100-4H3v-2a2 2 0 012-2h2V7a2 2 0 002-2h3z',
        'calendar' => 'M8 2v4M16 2v4M3 10h18M5 6h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z',
        'bowl' => 'M4 12h16a8 8 0 01-16 0zM9 4.5L10.5 7M15 4.5L13.5 7M12 3v5',
        'help' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9a2.5 2.5 0 114.9.8c0 1.7-2.4 1.7-2.4 3.2M12 17h.01',
    ];

    // The one entry that best matches the current address is highlighted.
    $here = '/' . trim(request()->path(), '/');
    $best = null; $bestScore = 0;
    foreach ($menu as $items) {
        foreach ($items as $item) {
            foreach (is_array($item[2]) ? $item[2] : [[$item[0], $item[2]]] as [, $url]) {
                [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
                parse_str($query, $need);
                if ($here !== $path && ($path === '/admin' || !str_starts_with($here, $path . '/'))) continue;
                foreach ($need as $k => $v) if (request($k) !== $v) continue 2;
                $score = strlen($path) + count($need) * 1000;
                if ($score > $bestScore) { $best = $url; $bestScore = $score; }
            }
        }
    }

    $counts = [];
    try {
        $counts['comments'] = \App\Domains\Blog\Models\Comment::where('is_approved', false)->count();
        $counts['contacts'] = \App\Models\ContactMessage::whereNull('read_at')->count();
    } catch (\Throwable) {}
@endphp

@foreach($menu as $section => $items)
    <p class="adm-section">{{ $section }}</p>
    @foreach($items as $item)
        @php [$label, $icon, $target] = $item; $count = $counts[$item[3] ?? ''] ?? 0; @endphp
        @if(is_array($target))
            @php $open = in_array($best, array_column($target, 1), true); @endphp
            <div x-data="{ open: {{ $open ? 'true' : 'false' }} }">
                <button type="button" @click="open = !open" :aria-expanded="open" class="adm-link {{ $open ? 'open' : '' }}">
                    <svg class="adm-icon" viewBox="0 0 24 24"><path d="{{ $icons[$icon] }}"/></svg>
                    <span class="flex-1 text-left truncate">{{ $label }}</span>
                    <svg class="adm-chevron" :class="open && 'rotate-90'" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg>
                </button>
                <div x-show="open" x-cloak class="adm-sub">
                    @foreach($target as [$subLabel, $url])
                        <a href="{{ $url }}" class="adm-link {{ $best === $url ? 'on' : '' }}" @if($best === $url) aria-current="page" @endif>{{ $subLabel }}</a>
                    @endforeach
                </div>
            </div>
        @else
            <a href="{{ $target }}" class="adm-link {{ $best === $target ? 'on' : '' }}" @if($best === $target) aria-current="page" @endif>
                <svg class="adm-icon" viewBox="0 0 24 24"><path d="{{ $icons[$icon] }}"/></svg>
                <span class="flex-1 truncate">{{ $label }}</span>
                @if($count)<span class="adm-count">{{ $count > 99 ? '99+' : $count }}</span>@endif
            </a>
        @endif
    @endforeach
@endforeach
