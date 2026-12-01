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
const tabs = document.querySelector('[data-spy]');
if (tabs && 'IntersectionObserver' in window) {
    const links = [...tabs.querySelectorAll('a')];
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
        if (!e.isIntersecting) return;
        links.forEach((a) => a.classList.toggle('is-active', a.getAttribute('href') === `#${e.target.id}`));
        tabs.querySelector('.is-active')?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reduced() ? 'auto' : 'smooth' });
    }), { rootMargin: '-45% 0px -50% 0px' });
    document.querySelectorAll('[data-spy-target]').forEach((el) => io.observe(el));
}
