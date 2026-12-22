{{--
    When a background Livewire poll (e.g. the 30s database-notifications poll) fails because the
    session or an impersonation has ended, Livewire would pop its full-screen <dialog> error modal —
    which also throws "showModal ... already open as a non-modal dialog" when another dialog is open.
    Instead we catch an expired/unauthorised response and send the user to a fresh page (which the auth
    middleware redirects to login), with a quiet notice rather than a broken modal.
--}}
<script>
    document.addEventListener('livewire:init', () => {
        let handling = false;
        window.Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                // 419 = expired session/CSRF, 401 = unauthenticated, 403 after impersonation ends.
                if (status === 419 || status === 401 || status === 403) {
                    preventDefault(); // swallow Livewire's error <dialog>
                    if (handling) return;
                    handling = true;
                    try {
                        window.dispatchEvent(new CustomEvent('session-expired'));
                    } catch (e) {}
                    // Reload: the panel's auth middleware sends an expired session to the login page.
                    window.location.reload();
                }
            });
        });
    });
</script>
