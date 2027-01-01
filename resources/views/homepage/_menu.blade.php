@php
$_appMenuItems = \App\Domains\Pages\Http\Controllers\NavigationController::appMenuItems(auth()->check() && auth()->user()->isAdmin());
$_appMenuIcons = \App\Domains\Pages\Http\Controllers\NavigationController::$appMenuIcons;
@endphp
<nav aria-label="Explore" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-2">
    @foreach($_appMenuItems as $_item)
    <a href="{{ $_item['url'] }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-brand-50 dark:hover:bg-gray-700 hover:text-brand-600">
        <svg class="w-5 h-5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $_appMenuIcons[$_item['icon']] ?? $_appMenuIcons['pages'] }}"/></svg>
        {{ $_item['label'] }}
    </a>
    @endforeach
</nav>
