{{-- Left bar shared by every page that uses the shell. --}}
@include('homepage._menu')
@auth
<nav aria-label="My space" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-2">
    @foreach(['My hashtags' => '/hashtags', 'My badges' => '/my-badges', 'My wallet' => '/wallet', 'Polls' => '/polls', 'भिसा सेन्टर' => '/visa', 'Bookmarks' => '/bookmarks', 'Dashboard' => '/dashboard', 'My account' => '/account'] as $_label => $_url)
    <a href="{{ $_url }}" class="block px-3 py-2 rounded-lg text-sm font-semibold hover:bg-brand-50 dark:hover:bg-gray-700 {{ request()->is(ltrim($_url, '/') . '*') ? 'text-brand-600 bg-brand-50 dark:bg-gray-700' : 'text-gray-700 dark:text-gray-200' }}">{{ $_label }}</a>
    @endforeach
</nav>
@endauth
