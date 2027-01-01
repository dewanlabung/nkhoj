@php
    // Admin side bar. Add a new module's admin pages here: [label, icon, url] or [label, icon, [[label, url], ...]].
    // The data itself lives in AdminMenu — the search command palette shares it, so a new page added there shows up in both.
    $menu = \App\Domains\Admin\Services\AdminMenu::sections();
    $icons = \App\Domains\Admin\Services\AdminMenu::icons();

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
