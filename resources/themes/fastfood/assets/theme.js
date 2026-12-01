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

// Sticky category tabs with scroll-spy.
const tabs = document.querySelector('[data-spy]');
if (tabs) {
    const links = [...tabs.querySelectorAll('a')];
    const groups = [...document.querySelectorAll('[data-spy-target]')];
    const header = document.querySelector('.ws-ff-header');
    let locked = false;
    let unlockTimer = 0;

    // Headings land just under the header + tabs: measured at runtime, kept up to date.
    const measure = () => {
        const offset = (header?.offsetHeight ?? 0) + tabs.offsetHeight + 16;
        document.documentElement.style.setProperty('--ff-offset', `${offset}px`);
        tabs.style.top = `${header?.offsetHeight ?? 0}px`;
    };

    const setActive = (group) => {
        links.forEach((a) => {
            const on = a.getAttribute('href') === `#${group.id}`;
            a.classList.toggle('is-active', on);
            if (on) {
                a.setAttribute('aria-current', 'true');
                tabs.scrollTo({ left: a.offsetLeft - tabs.clientWidth / 2 + a.clientWidth / 2, behavior: reduced() ? 'auto' : 'smooth' });
            } else {
                a.removeAttribute('aria-current');
            }
        });
    };

    // Active = the last section whose top is at or above the tabs' bottom + 24 px; at the very bottom, the last one.
    const update = () => {
        if (locked) return;
        const line = tabs.getBoundingClientRect().bottom + 24;
        let current = groups[0];
        for (const g of groups) if (g.getBoundingClientRect().top <= line) current = g;
        if (innerHeight + scrollY >= document.documentElement.scrollHeight - 2) current = groups[groups.length - 1];
        setActive(current);
    };

    const unlock = () => {
        clearTimeout(unlockTimer);
        locked = false;
        update();
    };

    links.forEach((a) => a.addEventListener('click', (e) => {
        const target = document.querySelector(a.getAttribute('href'));
        if (!target) return;
        e.preventDefault();
        setActive(target);
        locked = true;
        target.scrollIntoView({ behavior: reduced() ? 'auto' : 'smooth', block: 'start' });
        history.replaceState(null, '', a.getAttribute('href'));
        // Spy resumes when the smooth scroll ends (scrollend), with a timeout for older browsers.
        clearTimeout(unlockTimer);
        unlockTimer = setTimeout(unlock, 1200);
        addEventListener('scrollend', () => {
            clearTimeout(unlockTimer);
            unlockTimer = setTimeout(() => {
                locked = false;
            }, 50);
        }, { once: true });
    }));

    let queued = false;
    addEventListener('scroll', () => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            update();
        });
    }, { passive: true });
    addEventListener('resize', measure);
    new ResizeObserver(measure).observe(tabs);
    measure();
    update();
}
