@extends('layouts.app')
@section('shell', 'left')

@section('title', $page->meta_title ?: $page->title)
@section('description', $page->meta_description ?: '')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
<div class="lg:col-span-2 py-6">
    <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-6">{{ $page->title }}</h1>
    <div class="prose dark:prose-invert max-w-none text-gray-700 dark:text-gray-300 leading-relaxed">
        {!! $page->content !!}
    </div>
</div>

<aside class="space-y-6">
    @if(isset($sidebarWidgets) && $sidebarWidgets->isNotEmpty())
        @foreach($sidebarWidgets as $widget)
            @include('partials._widget', ['widget' => $widget, 'data' => $widgetData ?? []])
        @endforeach
    @endif
</aside>
</div>
@endsection
