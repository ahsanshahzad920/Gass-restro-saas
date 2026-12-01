import '../../../js/website.js';

// Back-to-top ring shows how far down the page the visitor is.
const root = document.documentElement;
const progress = () => root.style.setProperty('--p', String(Math.min(1, scrollY / Math.max(1, root.scrollHeight - innerHeight))));
addEventListener('scroll', progress, { passive: true });
progress();
