const show = (chart, index) => {
    const plot = chart.querySelector('.chart-plot');
    const tip = chart.querySelector('.chart-tip');
    const rows = [...chart.querySelectorAll('tbody tr')];
    const at = Math.min(rows.length - 1, Math.max(0, index));
    if (!tip || !rows.length) return;
    chart.dataset.at = at;

    // The table is the data. The tooltip only repeats one row of it.
    const cells = [...rows[at].children];
    const heads = [...chart.querySelectorAll('thead th')].slice(1);
    const title = document.createElement('p');
    title.textContent = cells[0].textContent;
    title.style.color = 'var(--color-ink-soft)';
    const lines = cells.slice(1).map((cell, i) => {
        const line = document.createElement('p');
        line.style.cssText = 'display:flex;align-items:center;gap:.5rem';
        const key = document.createElement('span');
        key.className = 'chart-key';
        key.style.background = heads[i].dataset.color;
        const value = document.createElement('b');
        value.textContent = cell.textContent;
        const name = document.createElement('span');
        name.textContent = heads[i].textContent;
        name.style.color = 'var(--color-ink-soft)';
        line.append(key, value, name);
        return line;
    });
    tip.replaceChildren(title, ...lines);
    tip.hidden = false;

    const share = chart.dataset.chart === 'line' ? (rows.length > 1 ? at / (rows.length - 1) : 0.5) : (at + 0.5) / rows.length;
    const side = share > 0.55 ? 'inset-inline-end' : 'inset-inline-start';
    tip.style.cssText = `${side}:calc(${(share > 0.55 ? 1 - share : share) * 100}% + 0.75rem)`;
    const cross = chart.querySelector('.chart-cross');
    if (cross) {
        cross.hidden = false;
        cross.style.insetInlineStart = `${share * 100}%`;
    }
    chart.querySelectorAll('.chart-slot').forEach((slot, i) => slot.toggleAttribute('data-on', i === at));
    plot.setAttribute('aria-valuenow', at + 1);
    plot.setAttribute('aria-valuetext', cells.map((cell, i) => (i ? `${heads[i - 1].textContent} ${cell.textContent}` : cell.textContent)).join(', '));
};
const hide = (chart) => {
    if (!chart) return;
    const tip = chart.querySelector('.chart-tip');
    if (tip) tip.hidden = true;
    const cross = chart.querySelector('.chart-cross');
    if (cross) cross.hidden = true;
    chart.querySelectorAll('[data-on]').forEach((slot) => slot.removeAttribute('data-on'));
};

document.addEventListener('pointermove', (event) => {
    const plot = event.target.closest?.('[data-chart] .chart-plot');
    if (!plot) return;
    const chart = plot.closest('[data-chart]');
    const box = plot.getBoundingClientRect();
    const rtl = getComputedStyle(plot).direction === 'rtl';
    const share = rtl ? (box.right - event.clientX) / box.width : (event.clientX - box.left) / box.width;
    const count = chart.querySelectorAll('tbody tr').length;
    show(chart, chart.dataset.chart === 'line' ? Math.round(share * (count - 1)) : Math.floor(share * count));
});
document.addEventListener('pointerout', (event) => {
    const plot = event.target.closest?.('[data-chart] .chart-plot');
    if (plot && !plot.contains(event.relatedTarget)) hide(plot.closest('[data-chart]'));
});
document.addEventListener('focusin', (event) => {
    if (event.target.matches('[data-chart] .chart-plot:focus-visible')) {
        const chart = event.target.closest('[data-chart]');
        show(chart, Number(chart.dataset.at ?? chart.querySelectorAll('tbody tr').length - 1));
    }
});
document.addEventListener('focusout', (event) => {
    if (event.target.matches('[data-chart] .chart-plot')) hide(event.target.closest('[data-chart]'));
});
document.addEventListener('keydown', (event) => {
    if (!event.target.matches?.('[data-chart] .chart-plot')) return;
    const chart = event.target.closest('[data-chart]');
    const forward = getComputedStyle(event.target).direction === 'rtl' ? -1 : 1;
    const at = Number(chart.dataset.at ?? 0);
    const to = { ArrowRight: at + forward, ArrowLeft: at - forward, Home: 0, End: 1e6 }[event.key];
    if (to !== undefined) {
        event.preventDefault();
        show(chart, to);
    } else if (event.key === 'Escape') hide(chart);
});
