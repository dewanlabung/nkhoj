{{-- Signing out also stops alerts to this browser, so the next person does not see them. --}}
<script>
document.addEventListener('submit', async e => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !/\/logout$/.test(form.getAttribute('action') || '') || !('serviceWorker' in navigator)) return;
    e.preventDefault();
    try {
        const registration = await navigator.serviceWorker.getRegistration();
        const sub = await registration?.pushManager.getSubscription();
        if (sub) await sub.unsubscribe();
    } catch {}
    form.submit();
});
</script>
