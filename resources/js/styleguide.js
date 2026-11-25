import './dashboard';
import './modules/dish';
import { read, write } from './modules/storage';

const setDirection = (dir) => {
    document.documentElement.dir = dir;
    document.querySelectorAll('[data-dir-set]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.dirSet === dir)));
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-dir-set]');
    if (!button) return;
    write('sg-dir', button.dataset.dirSet);
    setDirection(button.dataset.dirSet);
});

setDirection(read('sg-dir') ?? 'ltr');
