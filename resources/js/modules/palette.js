const dialog = () => document.querySelector('dialog[data-palette]');
const fold = (text) => text.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase();
let active = 0;

const rows = () => [...dialog().querySelectorAll('[role=option]:not([hidden])')];
const mark = (index) => {
    const list = rows();
    active = list.length ? (index + list.length) % list.length : 0;
    dialog().querySelectorAll('[role=option]').forEach((row) => row.setAttribute('aria-selected', 'false'));
    const row = list[active];
    row?.setAttribute('aria-selected', 'true');
    row?.scrollIntoView({ block: 'nearest' });
    const input = dialog().querySelector('input');
    row ? input.setAttribute('aria-activedescendant', row.id) : input.removeAttribute('aria-activedescendant');
};
const filter = () => {
    const words = fold(dialog().querySelector('input').value).split(/\s+/).filter(Boolean);
    dialog().querySelectorAll('[role=option]').forEach((row) => (row.hidden = !words.every((word) => fold(row.dataset.words).includes(word))));
    dialog().querySelectorAll('[role=group]').forEach((group) => (group.hidden = !group.querySelector('[role=option]:not([hidden])')));
    dialog().querySelector('[data-palette-none]').hidden = rows().length > 0;
    mark(0);
};
const open = () => {
    const element = dialog();
    if (!element || element.open) return;
    element.showModal();
    const input = element.querySelector('input');
    input.value = '';
    filter();
    input.focus();
};

document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && dialog()) {
        event.preventDefault();
        open();
        return;
    }
    if (!dialog()?.open) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        mark(active + (event.key === 'ArrowDown' ? 1 : -1));
    } else if (event.key === 'Enter') {
        event.preventDefault();
        rows()[active]?.click();
    }
});
document.addEventListener('input', (event) => {
    if (event.target.closest('dialog[data-palette]')) filter();
});
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-palette-open]')) open();
    const row = event.target.closest('dialog[data-palette] [role=option]');
    if (row) {
        dialog().close();
        location.assign(row.dataset.url);
    }
});
