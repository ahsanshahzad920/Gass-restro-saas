import '../../../js/website.js';

const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

// Cart button bounces on every add.
window.addEventListener('ws:added', () => {
    if (reduced()) return;
    document.querySelectorAll('[data-cart-target]').forEach((el) => {
        el.classList.remove('is-bump');
        void el.offsetWidth;
        el.classList.add('is-bump');
    });
});

// Sticky category tabs follow the section in view (scroll-spy).
// The active tab is the last section whose top has passed the bottom of the header + tabs.
const tabs = document.querySelector('[data-spy]');
if (tabs) {
    const links = [...tabs.querySelectorAll('a')];
    const groups = [...document.querySelectorAll('[data-spy-target]')];
    let active = null;
    const update = () => {
        const offset = tabs.getBoundingClientRect().bottom + 8;
        let current = groups[0];
        for (const g of groups) if (g.getBoundingClientRect().top <= offset) current = g;
        if (current === active) return;
        active = current;
        links.forEach((a) => {
            const on = a.getAttribute('href') === `#${current.id}`;
            a.classList.toggle('is-active', on);
            if (on) a.setAttribute('aria-current', 'true');
            else a.removeAttribute('aria-current');
        });
        const tab = tabs.querySelector('.is-active');
        if (tab) tabs.scrollTo({ left: tab.offsetLeft - tabs.clientWidth / 2 + tab.clientWidth / 2, behavior: reduced() ? 'auto' : 'smooth' });
    };
    let queued = false;
    addEventListener('scroll', () => {
        if (!queued) {
            queued = true;
            requestAnimationFrame(() => {
                queued = false;
                update();
            });
        }
    }, { passive: true });
    update();
}
