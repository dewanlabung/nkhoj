@php
$_links = [
    'News'      => ['/',          'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5'],
    'Questions' => ['/questions', 'M4 5h16v11H9l-5 4zM9 9h6M9 12h4'],
    'Events'    => ['/events',    'M4 6h16v14H4zM4 10h16M8 3v5M16 3v5'],
    'Reels'     => ['/reels',     'M4 5h16v14H4zM10 9l5 3-5 3z'],
    'Live'      => ['/live',      'M12 10a2 2 0 110 4 2 2 0 010-4zM7 7a7 7 0 000 10M17 7a7 7 0 010 10'],
    'Stories'   => ['/stories',   'M12 4a8 8 0 110 16 8 8 0 010-16zM12 8v8M8 12h8'],
    'Pages'     => ['/pages',     'M5 21V4h11l-2 4 2 4H5'],
    'Hashtags'  => ['/hashtags',  'M9 4L7 20M17 4l-2 16M5 9h15M4 15h15'],
    'Badges'    => ['/badges',    'M12 3a6 6 0 110 12 6 6 0 010-12zM9 14l-2 7 5-3 5 3-2-7'],
    'Trending'  => ['/trending',  'M4 17l6-6 4 4 6-8M15 7h5v5'],
];
@endphp
<nav aria-label="Explore" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-2">
    @foreach($_links as $_label => [$_url, $_path])
    <a href="{{ $_url }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-brand-50 dark:hover:bg-gray-700 hover:text-brand-600">
        <svg class="w-5 h-5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $_path }}"/></svg>
        {{ $_label }}
    </a>
    @endforeach
</nav>
