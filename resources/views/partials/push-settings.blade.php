{{-- Alerts on this phone or computer. Permission is only asked when the button is pressed. --}}
@php
    $_off = \Illuminate\Support\Facades\DB::table('notification_preferences')->where('user_id', auth()->id())->where('push', false)->pluck('type')->all();
@endphp
<section class="mb-6 rounded-xl border border-gray-100 dark:border-gray-700 p-4" x-data="pushSettings()">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white">Phone and computer alerts</h2>
    <p class="text-xs text-gray-500 mb-3">Get replies, messages and news from topics you follow, even when the site is closed. On an iPhone, first add the site to your Home Screen.</p>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" x-show="state === 'off'" x-cloak @click="enable()" :disabled="busy" class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold disabled:opacity-50">Turn on for this device</button>
        <button type="button" x-show="state === 'on'" x-cloak @click="test()" :disabled="busy" class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold disabled:opacity-50">Send a test alert</button>
        <button type="button" x-show="state === 'on'" x-cloak @click="disable()" :disabled="busy" class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">Turn off</button>
    </div>
    <p x-show="message" x-text="message" role="status" class="text-xs text-gray-600 dark:text-gray-300 mt-2"></p>
    <form method="POST" action="/push/preferences" class="mt-4 border-t border-gray-100 dark:border-gray-700 pt-3 space-y-1.5">
        @csrf
        @foreach(\App\Domains\Notification\Services\PushQueue::KINDS as $kind => $label)
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" name="{{ $kind }}" value="1" @checked(!in_array("push_{$kind}", $_off))> {{ $label }}</label>
        @endforeach
        <button class="mt-1 px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-xs font-semibold text-gray-700 dark:text-gray-200">Save choices</button>
    </form>
</section>
<script>
function pushSettings() {
    const send = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        body: JSON.stringify(body || {}),
    }).then(r => r.ok ? r.json() : r.json().catch(() => ({})).then(d => Promise.reject(new Error(d.message || 'The request failed. Refresh and try again.'))));
    const worker = () => navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready);
    const bytes = key => Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));

    return {
        state: 'unknown', message: '', busy: false,
        async init() {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) { this.message = 'This browser cannot receive alerts.'; return; }
            if (Notification.permission === 'denied') { this.message = 'Alerts are blocked for this site. Allow notifications in your browser settings.'; return; }
            const existing = await (await worker()).pushManager.getSubscription();
            // Saved again on each visit, so the account and the browser cannot drift apart.
            if (existing) { await send('/push/subscribe', existing.toJSON()).catch(() => {}); this.state = 'on'; } else this.state = 'off';
        },
        async run(task) {
            this.busy = true; this.message = '';
            try { await task(); } catch (e) { this.message = e.message || 'That did not work. Please try again.'; }
            this.busy = false;
        },
        enable() {
            return this.run(async () => {
                this.message = 'Turning on…';
                if (await Notification.requestPermission() !== 'granted') { this.message = 'Alerts were not allowed.'; return; }
                const { key } = await fetch('/push/key', { headers: { Accept: 'application/json' } }).then(r => r.json());
                const sub = await (await worker()).pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });
                await send('/push/subscribe', sub.toJSON());
                this.state = 'on'; this.message = 'Alerts are on for this device.';
            });
        },
        disable() {
            return this.run(async () => {
                const sub = await (await worker()).pushManager.getSubscription();
                if (sub) { await send('/push/unsubscribe', { endpoint: sub.endpoint }); await sub.unsubscribe(); }
                this.state = 'off'; this.message = 'Alerts are off for this device.';
            });
        },
        test() {
            return this.run(async () => {
                const d = await send('/push/test');
                this.message = d.queued ? 'Test queued. It arrives within about a minute.' : 'No device is registered, or activity alerts are switched off below.';
            });
        },
    };
}
</script>
