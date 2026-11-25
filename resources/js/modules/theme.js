import { read, write } from './storage';

// Same key and values as Filament, so one choice covers every dashboard.
const dark = matchMedia('(prefers-color-scheme: dark)');
const current = () => read('theme') ?? 'system';

export const apply = () => {
    const choice = current();
    const theme = choice === 'system' ? (dark.matches ? 'dark' : 'light') : choice;
    document.documentElement.dataset.theme = theme;
    document.querySelectorAll('[data-theme-set]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.themeSet === choice)));
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-set]');
    if (!button) return;
    write('theme', button.dataset.themeSet);
    apply();
});
dark.addEventListener('change', apply);
if (document.documentElement.hasAttribute('data-themed')) apply();
