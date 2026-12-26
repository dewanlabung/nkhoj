// Close an announcement: hide it at once, then tell the server.
// Signed-in users are saved in announcement_dismissals; guests get a cookie.
// If the server call fails, the banner comes back on the next page load.
(function () {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('.js-announcement-close');
        if (!button) return;

        const banner = button.closest('.announcement');
        banner.hidden = true;

        try {
            const response = await fetch(button.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            banner.remove();
            if (!document.querySelector('#announcements .announcement')) {
                document.getElementById('announcements')?.remove();
            }
        } catch (e) {
            banner.hidden = false; // keep it visible so the user can retry
        }
    });
})();
