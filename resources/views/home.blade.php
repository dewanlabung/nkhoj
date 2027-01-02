@extends('layouts.app')
@section('shell', 'off')
@php $__seo = app(\App\Services\SeoHelper::class); @endphp
@section('title', $__seo->savedTitle('home', 'nkhoj — नेपाली समाचार'))
@if($__homeDesc = $__seo->savedDescription('home'))
@section('description', $__homeDesc)
@endif

@section('content')
@include('hashtags._welcome')

@php
// Default section order — admin can reorder/toggle via /admin/homepage
$sections = $homepageSections ?? \App\Http\Controllers\HomeController::getDefaultSections();
@endphp

{{-- ══ THREE COLUMNS: menu, magazine + community feed, highlights ══ --}}
<div id="home-layout" class="grid grid-cols-1 lg:grid-cols-[220px_minmax(0,1fr)_300px] gap-6 items-start">

    {{-- ══ LEFT: features menu and account ══ --}}
    <div class="hidden lg:block space-y-4">
        @include('homepage._menu')
        @auth
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="bg-gradient-to-r from-brand-500 to-indigo-600 px-4 py-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center text-white font-bold text-sm">
                        {{ strtoupper(substr(auth()->user()->name,0,1)) }}
                    </div>
                    <div>
                        <p class="text-white font-semibold text-sm">{{ auth()->user()->name }}</p>
                        <p class="text-white/60 text-xs">{{ auth()->user()->username }}</p>
                    </div>
                </div>
                <form method="POST" action="/logout" class="inline">
                    @csrf
                    <button class="text-xs text-white/60 hover:text-white">log out</button>
                </form>
            </div>
            <div class="p-4 space-y-3">
                <div class="grid grid-cols-2 gap-2">
                    <a href="/profile/{{ auth()->user()->username }}"
                        class="text-center py-2 text-sm font-semibold text-brand-600 bg-brand-50 hover:bg-brand-100 rounded-lg transition-colors border border-brand-200">
                        मेरो ब्लग
                    </a>
                    <a href="/posts/create"
                        class="text-center py-2 text-sm font-semibold text-white bg-brand-500 hover:bg-brand-600 rounded-lg transition-colors">
                        ✍ लेख्नुहोस्
                    </a>
                </div>
                <div class="border-t border-gray-100 dark:border-gray-700 pt-3">
                    <div class="flex border-b border-gray-100 dark:border-gray-700 mb-2 text-xs">
                        <span class="pb-1.5 px-2 font-semibold text-brand-600 border-b-2 border-brand-500">मेरो समाचार</span>
                        <a href="/dashboard" class="pb-1.5 px-2 text-gray-400 hover:text-gray-600">गतिविधि</a>
                        <a href="/following/feed" class="pb-1.5 px-2 text-gray-400 hover:text-gray-600">फलोइङ</a>
                    </div>
                    <p class="text-xs text-gray-400 text-center py-3 font-nepali">नयाँ समाचार छैन।</p>
                </div>
            </div>
        </div>
        @else
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 text-center">
            <div class="text-4xl mb-3">✍️</div>
            <h3 class="font-bold text-gray-900 dark:text-white mb-1 font-nepali">नखोजमा सामेल हुनुहोस्</h3>
            <p class="text-xs text-gray-400 mb-4">हजारौं नेपाली पाठकसँग आफ्नो कथा साझा गर्नुहोस्।</p>
            <a href="/register" class="block text-center bg-brand-500 text-white font-semibold text-sm py-2.5 rounded-lg hover:bg-brand-600 transition-colors mb-2">
                Free मा सुरु गर्नुहोस्
            </a>
            <a href="/login" class="block text-center text-sm text-gray-400 hover:text-gray-600">साइन इन</a>
        </div>
        @endauth

    </div>

    {{-- ══ MAIN COLUMN (sections rendered in configured order) ══ --}}
    <div id="home-main" class="flex flex-col min-w-0">

        @foreach($sections as $section)
        @if(($section['enabled'] ?? true)
            && !($section['key'] === 'hero_strip' && !\App\Services\SiteOption::on('show_featured_section'))
            && !($section['key'] === 'posts_feed' && !\App\Services\SiteOption::on('show_latest_posts')))
            @if($section['key'] === 'hero_strip')
                @include('homepage._hero_strip')
            @elseif($section['key'] === 'stories')
                <div class="order-first lg:order-none">@include('homepage._stories')</div>
            @elseif($section['key'] === 'home_top_widgets')
                @include('homepage._widgets_zone', ['zoneWidgets' => $homeTopWidgets])
            @elseif($section['key'] === 'category_tabs')
                @if(app(\App\Services\Topics::class)->settings()['show_topic_bar'])
                @include('homepage._category_tabs')
                @endif
            @elseif($section['key'] === 'editors_pick')
                <div class="hidden sm:block">@include('homepage._editors_pick')</div>
            @elseif($section['key'] === 'posts_feed')
                @include('partials.widget-zone', ['position' => 'latest_posts'])
                @include('homepage._posts_feed')
            @elseif($section['key'] === 'home_bottom_widgets')
                @include('homepage._widgets_zone', ['zoneWidgets' => $homeBottomWidgets])
            @endif
        @endif
        @endforeach

    </div>

    {{-- ══ RIGHT SIDEBAR ══ --}}
    <aside id="home-sidebar" class="space-y-4">

        @include('homepage._trending')
        @include('homepage._questions')
        @include('homepage._poll')

        @php
            $newsletterWidgets = $sidebarWidgets->where('type', 'newsletter');
            $otherSidebarWidgets = $sidebarWidgets->where('type', '!=', 'newsletter');
        @endphp

        @foreach($newsletterWidgets as $widget)
            @include('partials._widget', ['widget' => $widget, 'data' => $widgetData])
        @endforeach

        @if($otherSidebarWidgets->isNotEmpty())
            @foreach($otherSidebarWidgets as $widget)
                @include('partials._widget', ['widget' => $widget, 'data' => $widgetData])
            @endforeach
        @else
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
                <h3 class="font-bold text-gray-900 dark:text-white mb-3 text-sm">📂 विषयहरू</h3>
                <div class="space-y-1">
                    @foreach($categories as $cat)
                    <a href="/category/{{ $cat->slug }}"
                        class="flex items-center justify-between py-1.5 text-sm text-gray-600 dark:text-gray-300 hover:text-brand-600 dark:hover:text-brand-400 transition-colors group">
                        <span class="font-nepali text-sm">{{ $cat->name_ne ?? $cat->name_en }}</span>
                        <span class="text-xs text-gray-400 bg-gray-100 dark:bg-gray-700 px-2 py-0.5 rounded-full group-hover:bg-brand-50 dark:group-hover:bg-brand-900/30 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors">{{ $cat->posts_count }}</span>
                    </a>
                    @endforeach
                </div>
            </div>
        @endif

    </aside>
</div>

@push('scripts')
<script>
async function toggleFollow(btn, userId) {
    btn.disabled = true;
    try {
        const r = await fetch('/follow/' + userId, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }
        });
        const d = await r.json();
        if (d.action === 'followed') {
            btn.textContent = '✓ Following';
            btn.classList.add('border-brand-400', 'text-brand-600');
            btn.classList.remove('border-gray-300', 'text-gray-500');
            btn.dataset.following = 'true';
        } else if (d.action === 'requested') {
            btn.textContent = 'Requested';
            btn.classList.add('border-gray-300', 'text-gray-500');
            btn.classList.remove('border-brand-400', 'text-brand-600');
            btn.dataset.following = 'requested';
        } else {
            btn.textContent = '+ Add';
            btn.classList.remove('border-brand-400', 'text-brand-600', 'border-gray-300', 'text-gray-500');
            btn.dataset.following = 'false';
        }
    } catch(e) {}
    btn.disabled = false;
}
</script>
@endpush

@endsection
