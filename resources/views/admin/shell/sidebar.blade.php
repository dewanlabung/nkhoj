<aside class="adm-side w-64 flex-shrink-0 flex flex-col fixed lg:relative inset-y-0 left-0 z-50
    -translate-x-full lg:translate-x-0 transition-transform duration-200 lg:!transform-none"
    :class="sidebarOpen ? '!translate-x-0' : ''">

    <div class="adm-brand">
        <a href="/admin" class="flex items-center gap-3 min-w-0 flex-1">
            <span class="adm-logo"><svg viewBox="0 0 24 24"><path d="M13 3L5 14h6l-1 7 8-11h-6z"/></svg></span>
            <span class="min-w-0">
                <span class="adm-name truncate">{{ $siteName }}</span>
                <span class="adm-muted block text-xs">Admin Panel</span>
            </span>
        </a>
        <button type="button" @click="sidebarOpen = false" class="lg:hidden adm-muted text-2xl leading-none px-1" aria-label="Close menu">×</button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 pb-4" id="adm-nav">
        @include('admin.shell.menu')
    </nav>

    <div class="adm-account" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <div x-show="open" x-cloak class="adm-pop">
            <a href="/profile/{{ auth()->user()->username }}" class="adm-link">View profile</a>
            <a href="/account/settings" class="adm-link">Account settings</a>
            <a href="/account/password" class="adm-link">Change password</a>
            <a href="/" class="adm-link">Back to site</a>
            <form method="POST" action="/logout">@csrf<button type="submit" class="adm-link" style="color:#dc2626">Log out</button></form>
        </div>
        <button type="button" @click="open = !open" :aria-expanded="open" class="adm-card">
            <span class="adm-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="min-w-0 flex-1 text-left">
                <span class="block text-sm font-semibold truncate">{{ auth()->user()->name }}</span>
                <span class="adm-muted block text-xs truncate">{{ auth()->user()->email }}</span>
            </span>
            <svg class="adm-chevron" viewBox="0 0 24 24"><path d="M8 10l4-4 4 4M8 14l4 4 4-4"/></svg>
        </button>
    </div>
</aside>
<script>
    // Keep the current page's entry in view on a long menu.
    document.addEventListener('alpine:initialized', () => {
        const nav = document.getElementById('adm-nav'), on = nav && nav.querySelector('.adm-link.on');
        if (on) nav.scrollTop = Math.max(0, on.offsetTop - nav.offsetTop - nav.clientHeight / 2);
    });
</script>
