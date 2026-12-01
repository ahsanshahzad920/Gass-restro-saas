import '../../../js/website.js';

// Header: transparent over the hero, solid with blur once the page scrolls.
const header = document.querySelector('[data-scroll-header]');
if (header) {
    const set = () => header.classList.toggle('is-scrolled', scrollY > 24);
    set();
    addEventListener('scroll', set, { passive: true });
}
