import { read, write } from './storage';

const apply = (value) => {
    document.querySelectorAll('[data-density]').forEach((area) => (area.dataset.density = value));
    document.querySelectorAll('[data-density-set]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.densitySet === value)));
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-density-set]');
    if (!button) return;
    write('density', button.dataset.densitySet);
    apply(button.dataset.densitySet);
});

if (read('density')) apply(read('density'));
