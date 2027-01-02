{{-- Shared profile menu content: avatar row is rendered by the caller (collapsible inside the
     full hamburger menu, always-open inside the standalone "Me" sheet). This partial is just
     View Profile, the admin-editable middle section, and Sign Out — used in both places so they
     never drift apart. --}}
@auth
<a href="/profile/{{ auth()->user()->username ?? auth()->user()->name }}" @click="mobileMenu = false; profileSheet = false"
   class="flex items-center gap-3 px-4 py-3 text-sm font-semibold text-gray-900 dark:text-white hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors">
    <svg class="w-5 h-5 text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
    View Profile
</a>
@foreach(\App\Domains\Pages\Http\Controllers\NavigationController::profileMenuItems(auth()->user()->isAdmin()) as $profileItem)
<a href="{{ $profileItem['url'] }}" @click="mobileMenu = false; profileSheet = false" class="flex items-center gap-3 px-4 py-3 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors">
    <svg class="w-5 h-5 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ \App\Domains\Pages\Http\Controllers\NavigationController::$profileMenuIcons[$profileItem['icon']] ?? '' }}"/></svg>
    {{ $profileItem['label'] }}
</a>
@endforeach
<form method="POST" action="/logout" class="border-t border-gray-100 dark:border-gray-700">
    @csrf
    <button class="w-full flex items-center gap-3 px-4 py-3 text-sm font-semibold text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
        Sign Out
    </button>
</form>
@endauth
