const items = (menu) => [...menu.querySelectorAll('[role=menuitem]:not([disabled])')];
const toggle = (button, open) => {
    const menu = document.getElementById(button.getAttribute('aria-controls'));
    button.setAttribute('aria-expanded', String(open));
    menu.hidden = !open;
    if (open) items(menu)[0]?.focus();
};
const openButton = () => document.querySelector('[data-menu][aria-expanded=true]');

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-menu]');
    const opened = openButton();
    if (opened && opened !== button) toggle(opened, false);
    if (button) toggle(button, button.getAttribute('aria-expanded') !== 'true');
});

document.addEventListener('keydown', (event) => {
    const button = openButton();
    if (!button) {
        if (event.key === 'ArrowDown' && event.target.matches?.('[data-menu]')) {
            event.preventDefault();
            toggle(event.target, true);
        }
        return;
    }
    const list = items(document.getElementById(button.getAttribute('aria-controls')));
    const at = list.indexOf(document.activeElement);
    const move = { ArrowDown: at + 1, ArrowUp: at - 1 + list.length, Home: 0, End: list.length - 1 }[event.key];
    if (move !== undefined) {
        event.preventDefault();
        list[move % list.length]?.focus();
    } else if (event.key === 'Escape') {
        toggle(button, false);
        button.focus();
    } else if (event.key === 'Tab') {
        toggle(button, false);
    }
});
