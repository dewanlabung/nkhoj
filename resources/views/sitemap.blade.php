<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc>{{ url('/') }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>daily</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>1.0</priority>@endif
    </url>
    <url>
        <loc>{{ url('/search') }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>weekly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.6</priority>@endif
    </url>
    @foreach($posts as $post)
    <url>
        <loc>{{ url('/posts/' . $post->slug) }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_lastmod') !== 'none')<lastmod>{{ ($post->updated_at ?? $post->published_at)->toAtomString() }}</lastmod>@endif
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>monthly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.8</priority>@endif
    </url>
    @endforeach
    @foreach($categories as $cat)
    <url>
        <loc>{{ url('/topics/' . $cat->slug) }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>weekly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.7</priority>@endif
    </url>
    @endforeach
    @foreach($tags as $tag)
    <url>
        <loc>{{ url((app(\App\Services\Hashtags::class)->settings()['replace_tag_page'] ? '/hashtags/' : '/tag/') . rawurlencode($tag->slug)) }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>weekly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.5</priority>@endif
    </url>
    @endforeach
    @foreach($events as $event)
    <url>
        <loc>{{ url('/events/' . ($event->slug ?? $event->uuid)) }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_lastmod') !== 'none')<lastmod>{{ $event->updated_at->toAtomString() }}</lastmod>@endif
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>weekly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.7</priority>@endif
    </url>
    @endforeach
    @foreach($questions as $question)
    <url>
        <loc>{{ url('/questions/' . ($question->slug ?? $question->id)) }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_lastmod') !== 'none')<lastmod>{{ $question->updated_at->toAtomString() }}</lastmod>@endif
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>weekly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.6</priority>@endif
    </url>
    @endforeach
    @foreach($pages as $page)
    <url>
        <loc>{{ url('/pages/' . $page->slug) }}</loc>
        @if(\App\Services\SiteOption::get('sitemap_lastmod') !== 'none')<lastmod>{{ $page->updated_at->toAtomString() }}</lastmod>@endif
        @if(\App\Services\SiteOption::get('sitemap_frequency') !== 'none')<changefreq>weekly</changefreq>@endif
        @if(\App\Services\SiteOption::get('sitemap_priority') !== 'none')<priority>0.6</priority>@endif
    </url>
    @endforeach
</urlset>
