// Shared behaviour of every website theme: a small scroll-snap slider, accessible tabs, a promo
// countdown, the cookie choice and back-to-top. No jQuery, no slider library. Alpine comes with Livewire.
const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

// x-data="wsSlider({ auto: 6000 })" with x-ref="track" holding the slides.
window.wsSlider = (options = {}) => ({
    index: 0,
    count: 0,
    timer: null,
    auto: null,
    init() {
        const track = this.$refs.track;
        this.count = track.children.length;
        track.addEventListener('scroll', () => {
            const first = track.children[0];
            if (first) this.index = Math.round(Math.abs(track.scrollLeft) / (first.getBoundingClientRect().width || 1));
        }, { passive: true });
        if (options.auto && !reduced() && this.count > 1) {
            this.auto = options.auto;
            this.play();
            // Hold the slider still while the visitor is reading, pointing or tabbing through it, so the
            // CTA doesn't scroll out from under a click; resume when they leave. Also pause off-screen.
            ['mouseenter', 'focusin', 'pointerdown', 'touchstart'].forEach((e) => this.$el.addEventListener(e, () => this.pause(), { passive: true }));
            ['mouseleave', 'focusout'].forEach((e) => this.$el.addEventListener(e, () => this.play()));
            document.addEventListener('visibilitychange', () => (document.hidden ? this.pause() : this.play()));
        }
    },
    play() {
        if (!this.auto || reduced() || this.count <= 1) return;
        clearInterval(this.timer);
        this.timer = setInterval(() => this.next(true), this.auto);
    },
    pause() {
        clearInterval(this.timer);
        this.timer = null;
    },
    step() {
        const first = this.$refs.track.children[0];
        return first ? first.getBoundingClientRect().width + parseFloat(getComputedStyle(this.$refs.track).columnGap || 0) : 0;
    },
    dir() {
        return document.documentElement.dir === 'rtl' ? -1 : 1;
    },
    go(i) {
        this.index = (i + this.count) % this.count;
        this.$refs.track.scrollTo({ left: this.index * this.step() * this.dir(), behavior: reduced() ? 'auto' : 'smooth' });
    },
    next(wrap = false) {
        const track = this.$refs.track;
        const atEnd = Math.abs(track.scrollLeft) + track.clientWidth >= track.scrollWidth - 4;
        this.go(atEnd && wrap ? 0 : atEnd ? this.index : this.index + 1);
    },
    prev() {
        this.go(Math.max(0, this.index - 1));
    },
    keys(e) {
        const forward = this.dir() === 1 ? 'ArrowRight' : 'ArrowLeft';
        const back = this.dir() === 1 ? 'ArrowLeft' : 'ArrowRight';
        if (e.key === forward) { e.preventDefault(); this.next(); }
        if (e.key === back) { e.preventDefault(); this.prev(); }
    },
});

// x-data="wsTabs('first-key')": buttons with role=tab, arrow keys move between them.
window.wsTabs = (first) => ({
    active: first,
    select(key) {
        this.active = key;
    },
    keys(e) {
        const tabs = [...this.$el.querySelectorAll('[role=tab]')];
        const i = tabs.indexOf(document.activeElement);
        if (i < 0) return;
        const forward = document.documentElement.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
        const back = document.documentElement.dir === 'rtl' ? 'ArrowRight' : 'ArrowLeft';
        let n = null;
        if (e.key === forward) n = (i + 1) % tabs.length;
        if (e.key === back) n = (i - 1 + tabs.length) % tabs.length;
        if (e.key === 'Home') n = 0;
        if (e.key === 'End') n = tabs.length - 1;
        if (n !== null) { e.preventDefault(); tabs[n].focus(); tabs[n].click(); }
    },
});

// x-data="wsCountdown('2026-12-31T23:59:00Z')"
window.wsCountdown = (end) => ({
    d: 0, h: 0, m: 0, s: 0, done: false,
    init() {
        const tick = () => {
            const left = Math.max(0, new Date(end).getTime() - Date.now());
            this.done = left === 0;
            this.d = Math.floor(left / 864e5);
            this.h = Math.floor(left / 36e5) % 24;
            this.m = Math.floor(left / 6e4) % 60;
            this.s = Math.floor(left / 1e3) % 60;
        };
        tick();
        setInterval(tick, 1000);
    },
});

// Essential cookies only by default; the visitor's choice is remembered on this device.
window.wsCookies = () => ({
    open: false,
    init() {
        try { this.open = !localStorage.getItem('ws-cookies'); } catch { this.open = true; }
        // While the bar shows, floating buttons and the order bar move up so nothing is covered.
        document.documentElement.classList.toggle('ws-cookie-open', this.open);
    },
    choose(value) {
        try { localStorage.setItem('ws-cookies', value); } catch { /* private mode */ }
        this.open = false;
        document.documentElement.classList.remove('ws-cookie-open');
        window.dispatchEvent(new CustomEvent('ws-cookies', { detail: value }));
    },
});

window.wsBackTop = () => ({
    shown: false,
    init() {
        addEventListener('scroll', () => (this.shown = scrollY > 600), { passive: true });
    },
    up() {
        scrollTo({ top: 0, behavior: reduced() ? 'auto' : 'smooth' });
        document.getElementById('main')?.focus({ preventScroll: true });
    },
});

import './website-shop.js';

// One Pickup / Delivery / Dine-in choice for the whole site: header toggle, menu page and checkout share it.
// Kept on this device and in the site_mode cookie so the server can read it at checkout.
document.addEventListener('alpine:init', () => {
    const saved = (() => { try { return localStorage.getItem('ws-mode'); } catch { return null; } })();
    window.Alpine.store('order', {
        mode: ['pickup', 'delivery', 'dinein'].includes(saved) ? saved : 'pickup',
        set(mode) {
            this.mode = mode;
            try { localStorage.setItem('ws-mode', mode); } catch { /* private mode */ }
            document.cookie = `site_mode=${mode}; path=/; max-age=${60 * 60 * 24 * 90}; samesite=lax`;
        },
    });

    // Optimistic cart: the menu page updates the header badge, pill count and per-card "N in cart" the
    // instant a dish is added or changed, then reconciles with the server's authoritative totals
    // (cart-synced) and rolls back if the request fails. Totals (money) still follow the server render.
    window.Alpine.store('cart', {
        count: 0,
        total: 0,
        lines: {}, // itemId -> quantity of its plain lines
        qtyOf(id) { return this.lines[id] || 0; },
        hydrate(count, total, lines) {
            this.count = Number(count) || 0;
            this.total = Number(total) || 0;
            this.lines = lines && typeof lines === 'object' ? { ...lines } : {};
            this.paintBadge();
        },
        _shift(id, qty) {
            this.count = Math.max(0, this.count + qty);
            const next = { ...this.lines };
            const n = (next[id] || 0) + qty;
            if (n > 0) next[id] = n; else delete next[id];
            this.lines = next;
            this.paintBadge();
        },
        // Returns a rollback closure to call if the server rejects the change.
        add(id, qty, unit) {
            this.total += (Number(unit) || 0) * qty;
            this._shift(id, qty);
            return () => { this.total -= (Number(unit) || 0) * qty; this._shift(id, -qty); };
        },
        paintBadge() {
            document.querySelectorAll('[data-cart-count]').forEach((b) => {
                b.textContent = String(this.count);
                b.hidden = this.count === 0;
            });
        },
    });
});

// The server sends its authoritative cart totals after every cart action; the optimistic store reconciles.
window.addEventListener('cart-synced', (event) => {
    const store = window.Alpine?.store('cart');
    if (!store) return;
    const d = Array.isArray(event.detail) ? event.detail[0] : (event.detail || {});
    store.hydrate(d.count ?? 0, d.total ?? 0, d.lines ?? {});
});

// Menu page: chips highlight the category in view (scroll-spy); a click smooth-scrolls there and keeps the
// /menu/{category} address. The search icon opens instant search. x-data="menuSpy('c-12')".
window.menuSpy = (initial = null) => ({
    active: initial,
    searchOpen: false,
    observer: null,
    init() {
        const sections = [...document.querySelectorAll('[data-cat-section]')];
        this.observer = new IntersectionObserver((entries) => {
            const seen = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
            if (seen) this.setActive(seen.target.id);
        }, { rootMargin: '-140px 0px -60% 0px' });
        sections.forEach((s) => this.observer.observe(s));
        if (initial) requestAnimationFrame(() => document.getElementById(initial)?.scrollIntoView({ block: 'start' }));
        else if (sections[0]) this.active = sections[0].id;
    },
    setActive(id) {
        this.active = id;
        const chip = this.$refs.chips?.querySelector(`[data-target="${id}"]`);
        chip?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reduced() ? 'auto' : 'smooth' });
    },
    go(id, href) {
        document.getElementById(id)?.scrollIntoView({ block: 'start', behavior: reduced() ? 'auto' : 'smooth' });
        this.active = id;
        if (href && !href.includes('#')) history.replaceState(history.state, '', href);
    },
    openSearch() {
        this.searchOpen = true;
        this.$nextTick(() => this.$refs.search?.focus());
    },
    closeSearch() {
        this.searchOpen = false;
    },
    destroy() {
        this.observer?.disconnect();
    },
});

// The header cart badge follows the menu page's cart (Livewire) and bumps when it grows.
document.addEventListener('livewire:init', () => {
    const sync = () => {
        const source = document.querySelector('[data-mp-count]');
        if (!source) return;
        const count = Number(source.dataset.mpCount || 0);
        document.querySelectorAll('[data-cart-count]').forEach((badge) => {
            const before = Number(badge.textContent || 0);
            badge.textContent = String(count);
            badge.hidden = count === 0;
            if (count > before && !reduced()) {
                badge.classList.remove('is-bump');
                void badge.offsetWidth;
                badge.classList.add('is-bump');
            }
        });
    };
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(sync)));
});

// Checkout payments with the restaurant's OWN accounts. Provider scripts load only on the checkout page,
// straight from Stripe / PayPal (card data never touches our server).
const loadScript = (src) => new Promise((resolve, reject) => {
    const found = document.querySelector(`script[src="${src}"]`);
    if (found) { found.dataset.ready ? resolve() : found.addEventListener('load', resolve); return; }
    const s = Object.assign(document.createElement('script'), { src, async: true });
    s.addEventListener('load', () => { s.dataset.ready = '1'; resolve(); });
    s.addEventListener('error', reject);
    document.head.appendChild(s);
});

window.wsStripePay = (key, clientSecret, returnUrl) => ({
    ready: false, busy: false, error: '', stripe: null, elements: null,
    async init() {
        try {
            await loadScript('https://js.stripe.com/v3/');
            this.stripe = window.Stripe(key);
            const css = getComputedStyle(document.documentElement);
            this.elements = this.stripe.elements({ clientSecret, appearance: { theme: 'stripe', variables: { colorPrimary: css.getPropertyValue('--brand').trim() || '#e8590c', borderRadius: '10px' } } });
            this.$refs.element.innerHTML = '';
            const el = this.elements.create('payment', { layout: 'tabs' });
            el.on('ready', () => { this.ready = true; });
            el.mount(this.$refs.element);
        } catch (e) { this.error = 'Secure payment could not load. Please refresh the page.'; }
    },
    async pay() {
        if (this.busy) return;
        this.busy = true; this.error = '';
        // Only redirects when the method needs it (3-D Secure, wallets); otherwise we go to the tracker ourselves.
        const { error } = await this.stripe.confirmPayment({ elements: this.elements, confirmParams: { return_url: returnUrl }, redirect: 'if_required' });
        if (error) { this.error = error.message; this.busy = false; return; }
        window.location.href = returnUrl;
    },
});

window.wsPayPal = (clientId, currency) => ({
    async init() {
        try {
            await loadScript(`https://www.paypal.com/sdk/js?client-id=${encodeURIComponent(clientId)}&currency=${encodeURIComponent(currency)}&intent=capture&components=buttons`);
            window.paypal.Buttons({
                style: { layout: 'vertical', shape: 'pill', label: 'pay' },
                createOrder: async () => {
                    const id = await this.$wire.paypalStart();
                    if (!id) throw new Error('not-ready');
                    return id;
                },
                onApprove: (data) => this.$wire.paypalCapture(data.orderID),
                onError: () => {},
            }).render(this.$refs.buttons);
        } catch (e) { this.$refs.buttons.textContent = 'PayPal could not load. Please refresh the page.'; }
    },
});
