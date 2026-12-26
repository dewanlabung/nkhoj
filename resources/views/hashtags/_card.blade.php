{{-- Hover card for hashtag links, only on devices with a mouse. --}}
<script>
if (matchMedia('(hover: hover)').matches) {
    let card, timer, seen = {};
    const hide = () => { clearTimeout(timer); card?.remove(); card = null; };
    const leave = () => { clearTimeout(timer); timer = setTimeout(hide, 300); };
    const show = async link => {
        const slug = link.pathname.split('/').pop();
        const data = seen[slug] ??= await fetch('/hashtags/' + slug + '/card', { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null);
        if (!data || !link.matches(':hover')) return;
        hide();
        card = document.createElement('div');
        card.className = 'fixed z-50 w-56 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg p-3 text-gray-700 dark:text-gray-200';
        const box = link.getBoundingClientRect();
        card.style.left = Math.max(8, Math.min(box.left, innerWidth - 232)) + 'px';
        card.style.top = Math.max(8, Math.min(box.bottom + 6, innerHeight - 130)) + 'px';
        const add = (tag, cls, text) => { const el = document.createElement(tag); el.className = cls; el.textContent = text; card.append(el); return el; };
        add('p', 'font-bold text-sm', '#' + data.name);
        add('p', 'text-xs text-gray-400 mb-2', `${data.followers} followers · ${data.posts} posts · ${data.week} this week`);
        if (data.signedIn && !data.blocked) {
            const button = add('button', 'w-full py-1.5 rounded-full bg-brand-500 text-white text-xs font-bold', data.following ? '✓ Following' : '+ Follow');
            button.onclick = async () => {
                const r = await fetch(`/hashtags/${data.id}/follow`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                const result = await r.json();
                if (r.ok) { data.following = result.following; button.textContent = data.following ? '✓ Following' : '+ Follow'; }
                else button.textContent = result.error;
            };
        }
        card.onmouseenter = () => clearTimeout(timer);
        card.onmouseleave = leave;
        document.body.append(card);
    };
    const target = e => e.target.closest?.('a[href*="/tag/"], a[href*="/hashtags/"]');
    document.addEventListener('mouseover', e => { const link = target(e); if (link && !card?.contains(link)) { clearTimeout(timer); timer = setTimeout(() => show(link), 400); } });
    document.addEventListener('mouseout', e => { if (target(e)) leave(); });
    addEventListener('scroll', hide, { passive: true });
}
</script>
