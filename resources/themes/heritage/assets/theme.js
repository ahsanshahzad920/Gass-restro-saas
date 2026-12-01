import '../../../js/website.js';

// Pickup / Delivery / Dine-in: one choice per device, mirrored by every switch on the page.
window.wsMode = () => ({
    open: false,
    mode: (() => {
        try { return localStorage.getItem('ws-mode') || 'pickup'; } catch { return 'pickup'; }
    })(),
    init() {
        addEventListener('ws-mode', (e) => (this.mode = e.detail));
    },
    set(mode) {
        try { localStorage.setItem('ws-mode', mode); } catch { /* storage blocked */ }
        dispatchEvent(new CustomEvent('ws-mode', { detail: mode }));
    },
});

// Back-to-top ring shows how far down the page the visitor is.
const root = document.documentElement;
const progress = () => root.style.setProperty('--p', String(Math.min(1, scrollY / Math.max(1, root.scrollHeight - innerHeight))));
addEventListener('scroll', progress, { passive: true });
progress();
