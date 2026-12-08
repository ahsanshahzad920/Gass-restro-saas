import '../../../js/website.js';

const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

// "Add to cart" flies a little scoop to the cart pill (150–300 ms).
window.addEventListener('ws:added', (e) => {
    const from = e.detail.source?.getBoundingClientRect?.();
    const pill = document.querySelector('[data-cart-target]');
    if (!pill) return;
    pill.classList.remove('is-bump');
    void pill.offsetWidth;
    pill.classList.add('is-bump');
    if (!from || reduced()) return;
    const to = pill.getBoundingClientRect();
    const dot = Object.assign(document.createElement('span'), { className: 'ws-fly' });
    dot.style.left = `${from.left + from.width / 2}px`;
    dot.style.top = `${from.top + from.height / 2}px`;
    document.body.append(dot);
    dot.animate([{ transform: 'translate(-50%, -50%) scale(1)' }, { transform: `translate(${to.left + to.width / 2 - from.left - from.width / 2 - 8}px, ${to.top + to.height / 2 - from.top - from.height / 2 - 8}px) scale(.4)` }], { duration: 280, easing: 'cubic-bezier(.5,-.3,.6,1)' }).onfinish = () => dot.remove();
});
