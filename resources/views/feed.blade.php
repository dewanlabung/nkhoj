<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; use Illuminate\Support\Str; ?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:content="http://purl.org/rss/1.0/modules/content/">
@php
    $news = \App\Services\SiteOption::on('google_news_enabled', false);
    $full = $news && \App\Services\SiteOption::get('google_news_rss_content', 'full') === 'full';
@endphp
    <channel>
        <title>{{ $news ? \App\Services\SiteOption::get('google_news_publication_name', 'nkhoj') : 'nkhoj — नेपाली समाचार र ब्लग' }}</title>
        <link>{{ url('/') }}</link>
        <description>Nepal's leading multi-blog and news platform</description>
        <language>ne</language>
        <atom:link href="{{ url('/feed.xml') }}" rel="self" type="application/rss+xml"/>
        <lastBuildDate>{{ now()->toRfc2822String() }}</lastBuildDate>
        @foreach($posts as $post)
        <item>
            <title><![CDATA[{{ $post->title }}]]></title>
            <link>{{ url('/posts/' . $post->slug) }}</link>
            <guid isPermaLink="true">{{ url('/posts/' . $post->slug) }}</guid>
            <description><![CDATA[{{ $post->excerpt ?? Str::limit(strip_tags(collect($post->body)->pluck('content')->filter(fn ($c) => is_string($c))->implode(' ')), 300) }}]]></description>
            @if($full && !$post->is_pro && empty($post->content_locker_type))<content:encoded>{{ collect($post->body)->pluck('content')->filter(fn ($c) => is_string($c))->map(fn ($c) => \App\Support\TrustedHtml::sanitize($c))->implode("\n") }}</content:encoded>@endif
            <pubDate>{{ ($post->published_at ?? $post->created_at)->toRfc2822String() }}</pubDate>
            @if($post->author)<dc:creator>{{ $post->author->name }}</dc:creator>@endif
            @if($post->category)<category>{{ $post->category->name_en }}</category>@endif
            @if($post->thumbnail_url)<media:content url="{{ $post->thumbnail_url }}" medium="image"/>@endif
        </item>
        @endforeach
    </channel>
</rss>
