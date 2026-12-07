import '../../../js/website.js';

// Pickup / Delivery / Dine-in: one choice per device, mirrored by every switch on the page.
window.wsMode = () => ({
    open: false,
    // The shared site-wide choice ($store.order, in website.js): header, menu page and checkout follow it.
    get mode() {
        return window.Alpine.store('order').mode;
    },
    set(mode) {
        window.Alpine.store('order').set(mode);
    },
});

// Back-to-top ring shows how far down the page the visitor is.
const root = document.documentElement;
const progress = () => root.style.setProperty('--p', String(Math.min(1, scrollY / Math.max(1, root.scrollHeight - innerHeight))));
addEventListener('scroll', progress, { passive: true });
progress();
