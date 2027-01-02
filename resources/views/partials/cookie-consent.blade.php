{{-- Cookie consent banner (App\Support\CookieConsent). Analytics, AdSense and Admin > Ads zones load only after "Accept all". --}}
<style>#cookie-consent{left:.75rem;right:.75rem}@media (min-width:640px){#cookie-consent{left:auto;right:1rem;bottom:1rem;max-width:28rem}}</style>
<div id="cookie-consent" hidden role="dialog" aria-live="polite" aria-labelledby="cookie-consent-title"
     class="fixed bottom-3 z-50 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-lg p-4">
    <p id="cookie-consent-title" class="font-semibold text-sm text-gray-900 dark:text-white mb-1">{{ $consent['title'] }}</p>
    <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
        {{ $consent['description'] }}
        @if($consent['policy_url'])
        <a href="{{ $consent['policy_url'] }}" class="text-brand-500 underline">{{ $consent['policy'] }}</a>
        @endif
    </p>
    <div class="flex flex-wrap justify-end gap-2 mt-3">
        <button type="button" data-consent="necessary" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 text-xs font-semibold text-gray-700 dark:text-gray-200 rounded-lg">{{ $consent['necessary'] }}</button>
        <button type="button" data-consent="all" class="px-3 py-1.5 bg-brand-500 hover:bg-brand-600 text-white text-xs font-semibold rounded-lg">{{ $consent['accept'] }}</button>
    </div>
</div>
<script>
(function () {
    var NAME = @json(\App\Support\CookieConsent::COOKIE);
    var gaId = @json($gaId);
    var adsenseId = @json($adsenseId);
    var box = document.getElementById('cookie-consent');

    function read() {
        var m = document.cookie.match(new RegExp('(?:^|; )' + NAME + '=([^;]*)'));
        return m ? m[1] : null;
    }
    function load(src, attrs) {
        var s = document.createElement('script');
        s.async = true; s.src = src;
        for (var k in attrs) s.setAttribute(k, attrs[k]);
        document.head.appendChild(s);
    }
    function loadAll() {
        if (gaId) {
            load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(gaId), {});
            window.dataLayer = window.dataLayer || [];
            window.gtag = window.gtag || function () { dataLayer.push(arguments); };
            gtag('js', new Date());
            gtag('config', gaId);
        }
        if (adsenseId) {
            load('https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' + encodeURIComponent(adsenseId), { crossorigin: 'anonymous' });
        }
        // Ad zones from Admin > Ads wait in templates; scripts copied from a template don't run, so remake them.
        document.querySelectorAll('template[data-consent-ad]').forEach(function (tpl) {
            var frag = tpl.content.cloneNode(true);
            frag.querySelectorAll('script').forEach(function (old) {
                var s = document.createElement('script');
                for (var i = 0; i < old.attributes.length; i++) s.setAttribute(old.attributes[i].name, old.attributes[i].value);
                s.text = old.text;
                old.replaceWith(s);
            });
            tpl.replaceWith(frag);
        });
    }

    var choice = read();
    if (choice === 'all') { loadAll(); return; }
    if (choice === 'necessary') return;

    box.hidden = false;
    box.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-consent]');
        if (!btn) return;
        var value = btn.getAttribute('data-consent');
        document.cookie = NAME + '=' + value + '; max-age=' + (60 * 60 * 24 * 365) + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        box.hidden = true;
        if (value === 'all') loadAll();
    });
})();
</script>
