<?php

namespace App\Domains\Pages\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Models\Core\NavigationItem;
use App\Services\SiteSettingsService;
use App\Models\Blog\Category;
use App\Models\SocialPages\Page;
use App\Models\Blog\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class NavigationController extends Controller
{
    private function requireAdmin()
    {
        if (!auth()->check() || !in_array(auth()->user()->role, ['admin', 'editor'])) {
            abort(403);
        }
    }

    public function index(Request $request)
    {
        $this->requireAdmin();
        $lang  = $request->get('lang', 'en');
        $items = NavigationItem::whereNull('parent_id')
            ->where('language', $lang)
            ->orderBy('sort_order')
            ->with('children')
            ->get();

        $categories = Category::orderBy('name_en')->get();
        $pages      = Page::where('status', 'active')->orderBy('title')->get();
        $tags       = Tag::orderBy('name_en')->get();

        $settings  = self::loadSettings();
        // Opening this page stores the menus once — including seeding any newly-added position
        // (e.g. profile-drawer) that existed only in memory until now; front-end reads never write the file.
        $onDiskMenus = app(SiteSettingsService::class)->get()['menus'] ?? null;
        $onDiskPositions = $onDiskMenus === null ? [] : array_column($onDiskMenus, 'position');
        if ($onDiskMenus === null || !in_array('profile-drawer', $onDiskPositions) || !in_array('create-menu', $onDiskPositions)) {
            self::saveAndBust($settings);
        }
        $mobileMenus  = self::menusFor($settings, 'mobile-bottom-bar');
        $appMenus     = self::menusFor($settings, 'app-menu-grid');
        $profileMenus = self::menusFor($settings, 'profile-drawer');
        $createMenus  = self::menusFor($settings, 'create-menu');
        $mobileNavIcons = array_keys(self::$mobileNavIcons);
        $mobileNavIconPaths = self::$mobileNavIcons;
        $appMenuIcons = self::$appMenuIcons;
        $appMenuGradients = self::$appMenuGradients;
        $profileMenuIcons = self::$profileMenuIcons;
        $createMenuIcons = self::$createMenuIcons;

        // One flat, BeMusic-style list of every menu regardless of position — each knows
        // its own position, so the view can pick the right item editor (slots vs. tiles)
        // and mark it "Active" when it's the first (= active) menu for that position.
        $allMenus = $settings['menus'] ?? [];
        $activeMenuIds = [$mobileMenus[0]['id'] ?? null, $appMenus[0]['id'] ?? null, $profileMenus[0]['id'] ?? null, $createMenus[0]['id'] ?? null];

        return view('admin.navigation.index', compact('items', 'categories', 'pages', 'tags', 'lang', 'settings', 'mobileNavIcons', 'mobileNavIconPaths', 'appMenuIcons', 'appMenuGradients', 'profileMenuIcons', 'createMenuIcons', 'allMenus', 'activeMenuIds'));
    }

    public function store(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'label'     => 'required|string|max:120',
            'type'      => 'required|in:custom,category,page,tag,home',
            'url'       => 'nullable|string|max:500',
            'target_id' => 'nullable|integer',
            'language'  => 'required|string|max:10',
            'open_in'   => 'in:_self,_blank',
            'parent_id' => 'nullable|integer|exists:navigation_items,id',
        ]);

        $max = NavigationItem::where('language', $data['language'])
            ->where('parent_id', $data['parent_id'] ?? null)
            ->max('sort_order') ?? 0;

        NavigationItem::create(array_merge($data, ['sort_order' => $max + 1]));

        return back()->with('success', 'Menu item added.');
    }

    public function update(Request $request, int $id)
    {
        $this->requireAdmin();
        $item = NavigationItem::findOrFail($id);

        // Toggle-only call (from the active switch)
        if ($request->has('is_active') && count($request->all()) <= 2) {
            $item->update(['is_active' => (bool) $request->input('is_active')]);
            return response()->json(['ok' => true]);
        }

        $data = $request->validate([
            'label'     => 'required|string|max:120',
            'type'      => 'required|in:custom,category,page,tag,home',
            'url'       => 'nullable|string|max:500',
            'target_id' => 'nullable|integer',
            'open_in'   => 'in:_self,_blank',
        ]);
        $item->update($data);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }
        return back()->with('success', 'Menu item updated.');
    }

    public function quickAdd(Request $request)
    {
        $this->requireAdmin();
        $request->validate([
            'type'      => 'required|in:category,page,tag',
            'target_id' => 'required|integer',
            'language'  => 'required|string|max:10',
        ]);

        // Build label from the target
        $label = match($request->type) {
            'category' => Category::find($request->target_id)?->name_en ?? 'Category',
            'page'     => Page::find($request->target_id)?->title ?? 'Page',
            'tag'      => Tag::find($request->target_id)?->name_en ?? 'Tag',
            default    => 'Link',
        };

        $max = NavigationItem::where('language', $request->language)->max('sort_order') ?? 0;

        NavigationItem::create([
            'label'      => $label,
            'type'       => $request->type,
            'target_id'  => $request->target_id,
            'language'   => $request->language,
            'sort_order' => $max + 1,
            'is_active'  => true,
            'open_in'    => '_self',
        ]);

        return back()->with('success', "\"{$label}\" added to navigation.");
    }

    public function destroy(int $id)
    {
        $this->requireAdmin();
        NavigationItem::where('parent_id', $id)->delete();
        NavigationItem::findOrFail($id)->delete();
        return back()->with('success', 'Menu item deleted.');
    }

    public function reorder(Request $request)
    {
        $this->requireAdmin();
        $order = $request->input('order', []);
        foreach ($order as $i => $id) {
            NavigationItem::where('id', $id)->update(['sort_order' => $i]);
        }
        NavigationItem::forgetMenu();
        return response()->json(['ok' => true]);
    }

    public function updateSettings(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['home_page_link' => 'in:show,hide']);
        $s = $this->getSettings();
        $s['nav_home_page_link'] = $data['home_page_link'] ?? 'show';
        $this->saveSettings($s);
        return back()->with('success', 'Navigation settings saved.');
    }

    // ── Mobile Bottom Nav ──────────────────────────────────────

    public static array $mobileNavIcons = [
        'home'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>',
        'search'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>',
        'compass'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/><circle cx="12" cy="11" r="3"/>',
        'bell'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>',
        'bookmark'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>',
        'fire'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z"/>',
        'grid'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"/>',
        'user'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>',
        'story'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.069A1 1 0 0121 8.87v6.26a1 1 0 01-1.447.894L15 14M3 8a2 2 0 012-2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z"/>',
        'trending'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>',
        'write'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>',
    ];

    public static array $defaultMobileNav = [
        ['slot' => 0, 'icon' => 'home',     'label' => 'Home',    'url' => '/',              'type' => 'regular'],
        ['slot' => 1, 'icon' => 'search',   'label' => 'Explore', 'url' => '/search',        'type' => 'regular'],
        ['slot' => 2, 'icon' => 'write',    'label' => 'Write',   'url' => '/write',         'type' => 'center'],
        ['slot' => 3, 'icon' => 'bell',     'label' => 'Inbox',   'url' => '/notifications', 'type' => 'regular'],
        ['slot' => 4, 'icon' => 'user',     'label' => 'Me',      'url' => '/profile',       'type' => 'regular'],
    ];

    public function updateMobileNav(Request $request)
    {
        $this->requireAdmin();

        $incoming = $request->input('slots', []);
        $nav = [];

        foreach ($incoming as $i => $slot) {
            $type = ($i == 2) ? 'center' : 'regular';
            $nav[] = [
                'slot'  => (int) $i,
                'icon'  => $slot['icon']  ?? 'home',
                'label' => substr(trim($slot['label'] ?? ''), 0, 30),
                'url'   => substr(trim($slot['url']   ?? '/'), 0, 255),
                'type'  => $type,
            ];
        }

        if (count($nav) !== 5) {
            return back()->with('error', 'Mobile nav must have exactly 5 slots.')->withFragment('menus');
        }

        $this->writeMenuItems('mobile-bottom-bar', $nav, $request->input('menu_id'));

        return back()->with('success', 'Mobile navigation saved.')->withFragment('menus');
    }

    // ── App Menu (module shortcuts: desktop sidebar + mobile "More" grid) ──

    /**
     * Icon library for App Menu tiles. One shared set so a tile looks the same
     * wherever it renders (desktop sidebar row, mobile grid tile). Paths are
     * reused from existing icons already in use across the site (header,
     * homepage menu) so a given module keeps its familiar icon.
     */
    public static array $appMenuIcons = [
        'blog'          => 'M4 19.5A2.5 2.5 0 016.5 17H20M4 19.5A2.5 2.5 0 006.5 22H20V2H6.5A2.5 2.5 0 004 4.5v15z',
        'qa'            => 'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'events'        => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        'recipes'       => 'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z',
        'reels'         => 'M4 5h16v14H4zM10 9l5 3-5 3z',
        'live'          => 'M12 10a2 2 0 110 4 2 2 0 010-4zM7 7a7 7 0 000 10M17 7a7 7 0 010 10',
        'story'         => 'M12 4a8 8 0 110 16 8 8 0 010-16zM12 8v8M8 12h8',
        'poll'          => 'M8 13v7M12 9v11M16 5v15M4 20h16',
        'pages'         => 'M19 21l-7-5-7 5V5a2 2 0 012-2h10a2 2 0 012 2z',
        'topics'        => 'M4 6h16M4 12h10M4 18h7',
        'hashtag'       => 'M9 4L7 20M17 4l-2 16M5 9h15M4 15h15',
        'badge'         => 'M12 3a6 6 0 110 12 6 6 0 010-12zM9 14l-2 7 5-3 5 3-2-7',
        'trending'      => 'M4 17l6-6 4 4 6-8M15 7h5v5',
        'bell'          => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9',
        'bookmark'      => 'M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z',
        'star'          => 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z',
        'grid'          => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z',
        'support'       => 'M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z',
        'user'          => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
        'admin'         => 'M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18',
        'home'          => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
        'samaj'         => 'M17 21v-2a4 4 0 00-3-3.87M14 7a4 4 0 010 7.75M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2M9 11a4 4 0 100-8 4 4 0 000 8z',
    ];

    /** Named gradient presets so the admin picks a color, never types hex — all inline `style`, so no Tailwind purge risk. */
    public static array $appMenuGradients = [
        'indigo'  => ['#6366f1', '#8b5cf6'],
        'green'   => ['#10b981', '#059669'],
        'red'     => ['#ef4444', '#ec4899'],
        'purple'  => ['#7c3aed', '#a855f7'],
        'orange'  => ['#f97316', '#f59e0b'],
        'amber'   => ['#f59e0b', '#eab308'],
        'blue'    => ['#1a73e8', '#0d47a1'],
        'teal'    => ['#14b8a6', '#06b6d4'],
        'slate'   => ['#64748b', '#475569'],
        'crimson' => ['#ef4444', '#b91c1c'],
        'violet'  => ['#8b5cf6', '#6366f1'],
        'cyan'    => ['#06b6d4', '#0891b2'],
        'rose'    => ['#f43f5e', '#be123c'],
        'fuchsia' => ['#d946ef', '#a21caf'],
        'yellow'  => ['#eab308', '#ca8a04'],
        'sky'     => ['#0ea5e9', '#0369a1'],
        'lime'    => ['#84cc16', '#4d7c0f'],
        'emerald' => ['#10b981', '#047857'],
        'brand'   => ['#6366f1', '#4f46e5'],
    ];

    public static array $defaultAppMenu = [
        ['icon' => 'blog',     'label' => 'Blog',          'url' => '/blog',          'gradient' => 'orange',  'is_active' => true, 'admin_only' => false],
        ['icon' => 'qa',       'label' => 'Q&A',           'url' => '/questions',     'gradient' => 'green',   'is_active' => true, 'admin_only' => false],
        ['icon' => 'events',   'label' => 'Events',        'url' => '/events',        'gradient' => 'indigo',  'is_active' => true, 'admin_only' => false],
        ['icon' => 'recipes',  'label' => 'Recipes',       'url' => '/recipe',        'gradient' => 'red',     'is_active' => true, 'admin_only' => false],
        ['icon' => 'samaj',       'label' => 'Samaj',       'url' => '/samaj',        'gradient' => 'slate',   'is_active' => true, 'admin_only' => false],
        ['icon' => 'reels',    'label' => 'Reels',         'url' => '/reels',         'gradient' => 'cyan',    'is_active' => true, 'admin_only' => false],
        ['icon' => 'live',     'label' => 'Live',          'url' => '/live',          'gradient' => 'rose',    'is_active' => true, 'admin_only' => false],
        ['icon' => 'story',    'label' => 'Stories',       'url' => '/stories',       'gradient' => 'fuchsia', 'is_active' => true, 'admin_only' => false],
        ['icon' => 'poll',     'label' => 'Polls',         'url' => '/polls',         'gradient' => 'emerald', 'is_active' => true, 'admin_only' => false],
        ['icon' => 'pages',    'label' => 'Pages',         'url' => '/pages',         'gradient' => 'orange',  'is_active' => true, 'admin_only' => false],
        ['icon' => 'topics',   'label' => 'भिसा',          'url' => '/visa',          'gradient' => 'sky',     'is_active' => true, 'admin_only' => false],
        ['icon' => 'topics',   'label' => 'Topics',        'url' => '/topics',        'gradient' => 'brand',   'is_active' => true, 'admin_only' => false],
        ['icon' => 'hashtag',  'label' => 'Hashtags',      'url' => '/hashtags',      'gradient' => 'sky',     'is_active' => true, 'admin_only' => false],
        ['icon' => 'badge',    'label' => 'Badges',        'url' => '/badges',        'gradient' => 'lime',    'is_active' => true, 'admin_only' => false],
        ['icon' => 'trending', 'label' => 'Trending',      'url' => '/trending',      'gradient' => 'yellow',  'is_active' => true, 'admin_only' => false],
        ['icon' => 'bell',     'label' => 'Notifications', 'url' => '/notifications', 'gradient' => 'violet',  'is_active' => true, 'admin_only' => false],
        ['icon' => 'bookmark', 'label' => 'Saved',         'url' => '/bookmarks',     'gradient' => 'purple',  'is_active' => true, 'admin_only' => false],
        ['icon' => 'star',     'label' => 'Membership',    'url' => '/membership',    'gradient' => 'amber',   'is_active' => true, 'admin_only' => false],
        ['icon' => 'grid',     'label' => 'Dashboard',     'url' => '/dashboard',     'gradient' => 'blue',    'is_active' => true, 'admin_only' => false],
        ['icon' => 'support',  'label' => 'Support',       'url' => '/support',       'gradient' => 'teal',    'is_active' => true, 'admin_only' => false],
        ['icon' => 'admin',    'label' => 'Admin Panel',   'url' => '/admin',         'gradient' => 'crimson', 'is_active' => true, 'admin_only' => true],
    ];

    /** Active (and, for a guest/non-admin caller, non-admin-only) items, ready to render — shared by the desktop sidebar and the mobile "More" grid. */
    public static function appMenuItems(bool $isAdmin): array
    {
        $all = Cache::remember('app_menu_items', 600, fn () =>
            self::activeMenu(self::loadSettings(), 'app-menu-grid')['items'] ?? self::$defaultAppMenu
        );

        return array_values(array_filter($all, fn ($item) =>
            ($item['is_active'] ?? true) && (!($item['admin_only'] ?? false) || $isAdmin)
        ));
    }

    /** The 5-slot mobile bottom bar, ready to render. Cached like appMenuItems() so the layout that includes
     *  it on every page load (app.blade.php) doesn't re-read and json_decode site_settings.json each time. */
    public static function mobileNavItems(): array
    {
        return Cache::remember('mobile_nav_items', 600, fn () =>
            self::activeMenu(self::loadSettings(), 'mobile-bottom-bar')['items'] ?? self::$defaultMobileNav
        );
    }

    public function updateAppMenu(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'items'               => 'required|array|min:1|max:40',
            'items.*.icon'        => 'required|string|in:' . implode(',', array_keys(self::$appMenuIcons)),
            'items.*.label'       => 'required|string|max:40',
            'items.*.url'         => 'required|string|max:255',
            'items.*.gradient'    => 'required|string|in:' . implode(',', array_keys(self::$appMenuGradients)),
            'items.*.is_active'   => 'nullable|boolean',
            'items.*.admin_only'  => 'nullable|boolean',
        ]);

        $items = array_map(fn ($item) => [
            'icon'       => $item['icon'],
            'label'      => $item['label'],
            'url'        => $item['url'],
            'gradient'   => $item['gradient'],
            'is_active'  => (bool) ($item['is_active'] ?? false),
            'admin_only' => (bool) ($item['admin_only'] ?? false),
        ], $data['items']);

        $this->writeMenuItems('app-menu-grid', $items, $request->input('menu_id'));

        return back()->with('success', 'App menu saved.')->withFragment('menus');
    }

    // ── Profile Drawer (mobile "Me" pull-up menu's configurable middle section) ──
    // The profile card (avatar + name, top) and Sign Out (bottom) stay pinned in the
    // Blade view — they depend on the logged-in user and a CSRF logout form, so they
    // don't fit a generic label/url/icon list. Only the items between them are this.

    public static array $profileMenuIcons = [
        'hashtag'  => 'M9 4L7 20M17 4l-2 16M5 9h15M4 15h15',
        'badge'    => 'M12 3a6 6 0 110 12 6 6 0 010-12zM9 14l-2 7 5-3 5 3-2-7',
        'wallet'   => 'M3 7a2 2 0 012-2h11a2 2 0 012 2v1h1a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7zm14 4a1.5 1.5 0 100 3 1.5 1.5 0 000-3z',
        'settings' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z',
        'star'     => 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z',
        'support'  => 'M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z',
        'grid'     => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z',
        'admin'    => 'M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18',
    ];

    public static array $defaultProfileMenu = [
        ['icon' => 'hashtag',  'label' => 'Hashtags',   'url' => '/hashtags', 'is_active' => true, 'admin_only' => false],
        ['icon' => 'badge',    'label' => 'Badges',     'url' => '/badges',   'is_active' => true, 'admin_only' => false],
        ['icon' => 'wallet',   'label' => 'My wallet',  'url' => '/wallet',   'is_active' => true, 'admin_only' => false],
        ['icon' => 'settings', 'label' => 'My Account', 'url' => '/account',  'is_active' => true, 'admin_only' => false],
    ];

    /** Active (and, for a guest/non-admin caller, non-admin-only) items for the mobile "Me" drawer's middle section. */
    public static function profileMenuItems(bool $isAdmin): array
    {
        $all = Cache::remember('profile_menu_items', 600, fn () =>
            self::activeMenu(self::loadSettings(), 'profile-drawer')['items'] ?? self::$defaultProfileMenu
        );

        return array_values(array_filter($all, fn ($item) =>
            ($item['is_active'] ?? true) && (!($item['admin_only'] ?? false) || $isAdmin)
        ));
    }

    public function updateProfileMenu(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'items'               => 'required|array|min:1|max:12',
            'items.*.icon'        => 'required|string|in:' . implode(',', array_keys(self::$profileMenuIcons)),
            'items.*.label'       => 'required|string|max:40',
            'items.*.url'         => 'required|string|max:255',
            'items.*.is_active'   => 'nullable|boolean',
            'items.*.admin_only'  => 'nullable|boolean',
        ]);

        $items = array_map(fn ($item) => [
            'icon'       => $item['icon'],
            'label'      => $item['label'],
            'url'        => $item['url'],
            'is_active'  => (bool) ($item['is_active'] ?? false),
            'admin_only' => (bool) ($item['admin_only'] ?? false),
        ], $data['items']);

        $this->writeMenuItems('profile-drawer', $items, $request->input('menu_id'));

        return back()->with('success', 'Profile menu saved.')->withFragment('menus');
    }

    // ── Create Menu (the "+" button's slide-up: quick links to each content ──
    // ── type, Sngine-style). Shared by every page through layouts.app, so a  ──
    // ── module like Samaj that uses the same layout gets the same menu —    ──
    // ── there is nothing module-specific to duplicate.                      ──

    public static array $createMenuIcons = [
        'article'           => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'sorted_list'       => 'M4 6h16M4 10h16M4 14h16M4 18h16',
        'table_of_contents' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1',
        'trivia_quiz'       => 'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'personality_quiz'  => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
        'poll'              => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
        'recipe'            => 'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z',
        'event'             => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        'question'          => 'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'samaj'             => 'M17 21v-2a4 4 0 00-3-3.87M14 7a4 4 0 010 7.75M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2M9 11a4 4 0 100-8 4 4 0 000 8z',
        'story'             => 'M15 10l4.553-2.069A1 1 0 0121 8.87v6.26a1 1 0 01-1.447.894L15 14M3 8a2 2 0 012-2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z',
        'blog'              => 'M4 19.5A2.5 2.5 0 016.5 17H20M4 19.5A2.5 2.5 0 006.5 22H20V2H6.5A2.5 2.5 0 004 4.5v15z',
        'page'              => 'M19 21l-7-5-7 5V5a2 2 0 012-2h10a2 2 0 012 2z',
        'group'             => 'M17 21v-2a4 4 0 00-4-4H7a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75',
    ];

    public static array $defaultCreateMenu = [
        ['icon' => 'article',           'label' => 'Article',            'description' => 'An article with images and embed videos',      'url' => '/posts/create?format=article',          'gradient' => 'blue',     'popular' => true,  'is_active' => true, 'admin_only' => false],
        ['icon' => 'sorted_list',       'label' => 'Sorted List',        'description' => 'A list-based article',                          'url' => '/posts/create?format=sorted_list',      'gradient' => 'orange',   'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'table_of_contents', 'label' => 'Table of Contents',  'description' => 'List of links based on headings',               'url' => '/posts/create?format=table_of_contents','gradient' => 'teal',     'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'trivia_quiz',       'label' => 'Trivia Quiz',        'description' => 'Quizzes with right and wrong answers',          'url' => '/posts/create?format=trivia_quiz',      'gradient' => 'amber',    'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'personality_quiz',  'label' => 'Personality Quiz',   'description' => 'Quizzes with custom results',                   'url' => '/posts/create?format=personality_quiz', 'gradient' => 'purple',   'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'poll',              'label' => 'Poll',               'description' => 'Get user opinions about something',             'url' => '/posts/create?format=poll',             'gradient' => 'indigo',   'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'recipe',            'label' => 'Recipe',             'description' => 'A list of ingredients and directions',          'url' => '/recipe/create',                        'gradient' => 'crimson',  'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'event',             'label' => 'Event',              'description' => 'Scheduled events with location and map',        'url' => '/events/create',                        'gradient' => 'violet',   'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'question',          'label' => 'Ask Question',       'description' => 'Post a Q&A question for community',            'url' => '/ask-question',                         'gradient' => 'emerald',  'popular' => false, 'is_active' => true, 'admin_only' => false],
        ['icon' => 'samaj',             'label' => 'Create Samaj',       'description' => 'Start a group others can join and post into',   'url' => '/samaj/create',                         'gradient' => 'sky',      'popular' => false, 'is_active' => true, 'admin_only' => false],
    ];

    /** Active (and, for a guest/non-admin caller, non-admin-only) items for the "+" create menu — shared by
     *  every page through layouts.app (Samaj and any other module included, since they use the same layout). */
    public static array $defaultCreateMenuLayout = ['columns' => 3, 'card_size' => 'small'];

    public static function createMenuItems(bool $isAdmin): array
    {
        $all = Cache::remember('create_menu_items', 600, fn () =>
            self::activeMenu(self::loadSettings(), 'create-menu')['items'] ?? self::$defaultCreateMenu
        );

        return array_values(array_filter($all, fn ($item) =>
            ($item['is_active'] ?? true) && (!($item['admin_only'] ?? false) || $isAdmin)
        ));
    }

    /** Per-row column count (2 or 3) and card size (small/medium) for the create-menu grid — an
     *  admin-set layout option, not per-item, so it lives on the menu record next to "items". */
    public static function createMenuLayout(): array
    {
        return Cache::remember('create_menu_layout', 600, function () {
            $menu = self::activeMenu(self::loadSettings(), 'create-menu');
            return [
                'columns'   => (int) ($menu['columns'] ?? self::$defaultCreateMenuLayout['columns']),
                'card_size' => $menu['card_size'] ?? self::$defaultCreateMenuLayout['card_size'],
            ];
        });
    }

    public function updateCreateMenu(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'items'               => 'required|array|min:1|max:30',
            'items.*.icon'        => 'required|string|in:' . implode(',', array_keys(self::$createMenuIcons)),
            'items.*.label'       => 'required|string|max:40',
            'items.*.description' => 'nullable|string|max:120',
            'items.*.url'         => 'required|string|max:255',
            'items.*.gradient'    => 'required|string|in:' . implode(',', array_keys(self::$appMenuGradients)),
            'items.*.popular'     => 'nullable|boolean',
            'items.*.is_active'   => 'nullable|boolean',
            'items.*.admin_only'  => 'nullable|boolean',
            'columns'             => 'nullable|integer|in:2,3',
            'card_size'           => 'nullable|string|in:small,medium',
        ]);

        $items = array_map(fn ($item) => [
            'icon'        => $item['icon'],
            'label'       => $item['label'],
            'description' => $item['description'] ?? '',
            'url'         => $item['url'],
            'gradient'    => $item['gradient'],
            'popular'     => (bool) ($item['popular'] ?? false),
            'is_active'   => (bool) ($item['is_active'] ?? false),
            'admin_only'  => (bool) ($item['admin_only'] ?? false),
        ], $data['items']);

        $this->writeMenuItems('create-menu', $items, $request->input('menu_id'), [
            'columns'   => (int) ($data['columns'] ?? self::$defaultCreateMenuLayout['columns']),
            'card_size' => $data['card_size'] ?? self::$defaultCreateMenuLayout['card_size'],
        ]);

        return back()->with('success', 'Create menu saved.')->withFragment('menus');
    }

    // ── Menus: multiple named menus per position (borrowed from BeMusic's ──
    // ── admin "Menus" manager) — each position still has its own item     ──
    // ── shape and validation (mobile nav's forced 5-slot/center rule,     ──
    // ── app menu's tile/gradient rule), so a menu belongs to exactly one  ──
    // ── position, not several at once the way BeMusic's single generic   ──
    // ── item shape allows. The first menu saved for a position is the    ──
    // ── one that renders; "Make active" reorders them.                  ──

    public static array $positions = [
        'app-menu-grid'     => 'App Menu (hamburger grid + desktop sidebar)',
        'mobile-bottom-bar' => 'Mobile Bottom Nav',
        'profile-drawer'    => 'Profile Drawer (mobile "Me" menu)',
        'create-menu'       => 'Create Menu ("+" button)',
    ];

    public function storeMenu(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'name'     => 'required|string|max:60',
            'position' => 'required|in:' . implode(',', array_keys(self::$positions)),
        ]);

        $settings = self::loadSettings();
        $current  = self::activeMenu($settings, $data['position']);
        $settings['menus'][] = [
            'id'       => 'menu-' . Str::random(10),
            'name'     => $data['name'],
            'position' => $data['position'],
            // Start from a copy of whatever is live there now, so the admin edits a duplicate instead of an empty menu.
            'items'    => $current['items'] ?? match ($data['position']) {
                'mobile-bottom-bar' => self::$defaultMobileNav,
                'profile-drawer'    => self::$defaultProfileMenu,
                'create-menu'       => self::$defaultCreateMenu,
                default             => self::$defaultAppMenu,
            },
        ];
        self::saveAndBust($settings);

        return back()->with('success', "\"{$data['name']}\" created.")->withFragment('menus');
    }

    public function renameMenu(Request $request, string $menuId)
    {
        $this->requireAdmin();
        $data = $request->validate(['name' => 'required|string|max:60']);

        $settings = self::loadSettings();
        $index    = self::findMenuIndex($settings, $menuId);
        abort_unless($index !== null, 404);

        $settings['menus'][$index]['name'] = $data['name'];
        self::saveAndBust($settings);

        return back()->with('success', 'Menu renamed.')->withFragment('menus');
    }

    public function activateMenu(string $menuId)
    {
        $this->requireAdmin();
        $settings = self::loadSettings();
        $index    = self::findMenuIndex($settings, $menuId);
        abort_unless($index !== null, 404);

        $menu = $settings['menus'][$index];
        unset($settings['menus'][$index]);
        array_unshift($settings['menus'], $menu);
        $settings['menus'] = array_values($settings['menus']);
        self::saveAndBust($settings);

        return back()->with('success', "\"{$menu['name']}\" is now the active " . self::$positions[$menu['position']] . '.')->withFragment('menus');
    }

    public function destroyMenu(string $menuId)
    {
        $this->requireAdmin();
        $settings = self::loadSettings();
        $index    = self::findMenuIndex($settings, $menuId);
        abort_unless($index !== null, 404);

        $position = $settings['menus'][$index]['position'];
        $siblings = array_filter($settings['menus'], fn ($m) => $m['position'] === $position);
        if (count($siblings) <= 1) {
            return back()->with('error', 'Every position needs at least one menu — create another before deleting this one.')->withFragment('menus');
        }

        unset($settings['menus'][$index]);
        $settings['menus'] = array_values($settings['menus']);
        self::saveAndBust($settings);

        return back()->with('success', 'Menu deleted.')->withFragment('menus');
    }

    /** Replace the items of one specific menu (any menu, active or a draft) — used by updateAppMenu/updateMobileNav,
     *  which keep their own existing per-position validation and form markup. Falls back to whichever menu is
     *  currently active for $position when no $menuId is given (old form markup, and the public save buttons
     *  on the active menu's own card, don't need to know their own id). */
    private function writeMenuItems(string $position, array $items, ?string $menuId = null, array $extra = []): void
    {
        $settings = self::loadSettings();

        if ($menuId !== null) {
            $index = self::findMenuIndex($settings, $menuId);
            abort_if($index === null || $settings['menus'][$index]['position'] !== $position, 404);
        } else {
            $index = self::findActiveIndex($settings, $position);
        }

        $settings['menus'][$index]['items'] = $items;
        foreach ($extra as $key => $value) {
            $settings['menus'][$index][$key] = $value;
        }
        self::saveAndBust($settings);
    }

    /** @return array<int, array{id:string,name:string,position:string,items:array}> */
    private static function menusFor(array $settings, string $position): array
    {
        return array_values(array_filter($settings['menus'] ?? [], fn ($m) => $m['position'] === $position));
    }

    private static function activeMenu(array $settings, string $position): ?array
    {
        return self::menusFor($settings, $position)[0] ?? null;
    }

    private static function findMenuIndex(array $settings, string $menuId): ?int
    {
        foreach ($settings['menus'] ?? [] as $i => $menu) {
            if ($menu['id'] === $menuId) {
                return $i;
            }
        }
        return null;
    }

    /** Index of the first (= active) menu for $position, guaranteed to exist once loadSettings() has migrated. */
    private static function findActiveIndex(array $settings, string $position): int
    {
        foreach ($settings['menus'] as $i => $menu) {
            if ($menu['position'] === $position) {
                return $i;
            }
        }
        // Should not happen — loadSettings() always seeds one menu per known position.
        throw new \RuntimeException("No menu for position {$position}");
    }

    private static function loadSettings(): array
    {
        // Through the service so a first save keeps the shipped defaults.
        $settings = app(SiteSettingsService::class)->get();

        if (!isset($settings['menus'])) {
            $settings['menus'] = [
                ['id' => 'app-menu-1',   'name' => 'App Menu',         'position' => 'app-menu-grid',     'items' => $settings['app_menu']   ?? self::$defaultAppMenu],
                ['id' => 'mobile-nav-1', 'name' => 'Mobile Bottom Nav', 'position' => 'mobile-bottom-bar', 'items' => $settings['mobile_nav'] ?? self::$defaultMobileNav],
            ];
            unset($settings['app_menu'], $settings['mobile_nav']);
        }

        // Ensure every known position has at least one menu in memory, even before it's
        // ever been persisted — e.g. profile-drawer, added after mobile-bottom-bar/app-menu-grid
        // already existed on deployed sites.
        if (!self::menusFor($settings, 'profile-drawer')) {
            $settings['menus'][] = ['id' => 'profile-drawer-1', 'name' => 'Profile Drawer', 'position' => 'profile-drawer', 'items' => self::$defaultProfileMenu];
        }
        if (!self::menusFor($settings, 'create-menu')) {
            $settings['menus'][] = ['id' => 'create-menu-1', 'name' => 'Create Menu', 'position' => 'create-menu', 'items' => self::$defaultCreateMenu];
        }

        return $settings;
    }

    private static function saveAndBust(array $settings): void
    {
        app(SiteSettingsService::class)->save($settings);
        Cache::forget('app_menu_items');
        Cache::forget('mobile_nav_items');
        Cache::forget('profile_menu_items');
        Cache::forget('create_menu_items');
        Cache::forget('create_menu_layout');
    }

    private function getSettings(): array
    {
        return self::loadSettings();
    }

    private function saveSettings(array $data): void
    {
        self::saveAndBust($data);
    }
}
