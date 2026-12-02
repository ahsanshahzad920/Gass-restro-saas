const select = (tab) => {
    const list = tab.closest('[role=tablist]');
    list.querySelectorAll('[role=tab]').forEach((other) => {
        const on = other === tab;
        other.setAttribute('aria-selected', String(on));
        other.tabIndex = on ? 0 : -1;
        const panel = document.getElementById(other.getAttribute('aria-controls') ?? '');
        if (panel) panel.hidden = !on;
    });
};

document.addEventListener('click', (event) => {
    const tab = event.target.closest('[role=tab][aria-controls]');
    if (tab) select(tab);
});

document.addEventListener('keydown', (event) => {
    const tab = event.target.closest?.('[role=tab][aria-controls]');
    if (!tab) return;
    const tabs = [...tab.closest('[role=tablist]').querySelectorAll('[role=tab]')];
    const forward = document.documentElement.dir === 'rtl' ? -1 : 1;
    const at = tabs.indexOf(tab);
    const to = { ArrowRight: at + forward, ArrowLeft: at - forward, Home: 0, End: tabs.length - 1 }[event.key];
    if (to === undefined) return;
    event.preventDefault();
    const next = tabs[(to + tabs.length) % tabs.length];
    next.focus();
    select(next);
});
