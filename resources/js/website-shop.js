// Shop behaviour shared by every theme: background "Add", item modal, filters, concierge, upsell,
// reorder, reveal-on-scroll and the 3D hero start. Progressive: without JavaScript the same links
// and forms still work.
const shop = () => window.wsShop || {};
const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

export const money = (minor) => {
    const fmt = shop().currency || {};
    const c = fmt.style;
    if (!c) {
        return new Intl.NumberFormat(fmt.locale || 'en', { style: 'currency', currency: fmt.currency || 'USD' }).format(minor / 10 ** (fmt.exponent ?? 2));
    }
    const n = (Math.abs(minor) / 10 ** (fmt.exponent ?? 2)).toFixed(c.decimals).replace(/\B(?=(\d{3})+(?!\d))/g, c.thousands);
    const s = c.position === 'after' ? `${n} ${c.symbol}` : `${c.symbol}${/\p{L}$/u.test(c.symbol) ? ' ' : ''}${n}`;
    return (minor < 0 ? '-' : '') + s;
};

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch]);

async function post(url, body) {
    const res = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(body), credentials: 'same-origin' });
    const data = await res.json().catch(() => ({}));
    if (res.status === 409 && data.choose) {
        location.href = data.choose;
        return null;
    }
    if (!res.ok) throw new Error(data.message || 'Could not add that');
    return data;
}

function updateCart(data) {
    document.querySelectorAll('[data-cart-count]').forEach((el) => (el.textContent = data.count));
    document.querySelectorAll('[data-cart-total]').forEach((el) => (el.textContent = data.total_label));
    document.querySelectorAll('[data-orderbar]').forEach((el) => (el.hidden = data.count === 0));
    if (data.qty) syncQty(data.qty);
}

// Card steppers: every card of the same dish shows the same quantity as the cart.
function syncQty(qty) {
    document.querySelectorAll('[data-qty-for]').forEach((el) => {
        const n = Number(qty[el.dataset.qtyFor] || 0);
        el.dataset.qty = String(n);
        const count = el.querySelector('[data-qty-count]');
        if (count) count.textContent = n;
    });
}

document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-qty-inc], [data-qty-dec]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    const box = btn.closest('[data-qty-for]');
    const next = Math.max(0, Number(box.dataset.qty || 0) + (btn.hasAttribute('data-qty-inc') ? 1 : -1));
    box.dataset.qty = String(next);
    box.querySelector('[data-qty-count]').textContent = next;
    try {
        const data = await post(url('set'), { item: Number(box.dataset.qtyFor), quantity: next });
        if (data) {
            updateCart(data);
            if (btn.hasAttribute('data-qty-inc')) window.dispatchEvent(new CustomEvent('ws:added', { detail: { ...data, source: btn } }));
        }
    } catch (err) {
        announce(err.message);
    }
}, true);
const url = (path) => shop().addUrl.replace(/\/?$/, '') + '/' + path;

// Saved favourites (this device only).
const favKey = 'ws-favourites';
const favs = () => {
    try { return JSON.parse(localStorage.getItem(favKey) || '[]'); } catch { return []; }
};
const paintFavs = () => document.querySelectorAll('[data-fav]').forEach((b) => b.setAttribute('aria-pressed', String(favs().includes(b.dataset.fav))));
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fav]');
    if (!b) return;
    e.stopPropagation();
    const list = favs();
    const next = list.includes(b.dataset.fav) ? list.filter((x) => x !== b.dataset.fav) : [...list, b.dataset.fav];
    try { localStorage.setItem(favKey, JSON.stringify(next)); } catch { /* storage blocked */ }
    paintFavs();
}, true);
paintFavs();

// Coupon chips: copy the code.
document.addEventListener('click', async (e) => {
    const chip = e.target.closest('[data-copy]');
    if (!chip) return;
    try {
        await navigator.clipboard.writeText(chip.dataset.copy);
        const label = chip.querySelector('[data-copy-label]');
        if (label) {
            const was = label.textContent;
            label.textContent = chip.dataset.copied || 'Copied ✓';
            setTimeout(() => (label.textContent = was), 2000);
        }
    } catch { /* clipboard blocked */ }
});
if (window.wsShop?.qty) queueMicrotask(() => syncQty(window.wsShop.qty));

function announce(text) {
    let live = document.getElementById('ws-live');
    if (!live) {
        live = Object.assign(document.createElement('p'), { id: 'ws-live', className: 'ws-toast', role: 'status' });
        document.body.append(live);
    }
    live.textContent = text;
    live.classList.add('is-on');
    clearTimeout(live._t);
    live._t = setTimeout(() => live.classList.remove('is-on'), 2200);
}

export async function addToCart(payload, source) {
    try {
        const data = await post(shop().addUrl, payload);
        if (!data) return null;
        updateCart(data);
        window.dispatchEvent(new CustomEvent('ws:added', { detail: { ...data, source } }));
        announce(`${data.added} ✓`);
        return data;
    } catch (e) {
        announce(e.message);
        return null;
    }
}
window.wsAddToCart = addToCart;
window.wsMoney = money;

// One-tap add: forms marked data-add.
document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-add]');
    if (!form) return;
    e.preventDefault();
    addToCart({ item: Number(form.item.value) }, form.querySelector('button'));
});

// Item modal: photo or 3D model, sizes, options, quantity, live price.
function openItem(data, trigger) {
    const dialog = document.getElementById('ws-item-modal');
    if (!dialog || typeof dialog.showModal !== 'function') return false;
    const body = dialog.querySelector('[data-item-body]');
    const media = data.glb
        ? `<model-viewer src="${esc(data.glb)}" alt="${esc(data.name)}" camera-controls ar ar-modes="webxr scene-viewer quick-look" ${reduced() ? '' : 'auto-rotate'} class="ws-modal-model"></model-viewer>`
        : data.image ? `<img src="${esc(data.image)}" alt="${esc(data.name)}" class="ws-modal-img">` : '';
    const sizes = data.sizes.length
        ? `<fieldset class="ws-opt" data-sizes><legend>Size</legend>${data.sizes.map((s, i) => `<label><input type="radio" name="variation" value="${s.id}" data-price="${s.price}" ${i === 0 ? 'checked' : ''}> ${esc(s.name)} <span>${money(s.price)}</span></label>`).join('')}</fieldset>`
        : '';
    const groups = data.groups.map((g) => `<fieldset class="ws-opt" data-min="${g.min}" data-max="${g.max}"><legend>${esc(g.name)} <small>${g.min > 0 ? `choose ${g.min === g.max ? g.min : `${g.min}–${g.max}`}` : `optional, up to ${g.max}`}</small></legend>${g.options.map((o) => `<label><input type="${g.max === 1 ? 'radio' : 'checkbox'}" name="g${g.id}" value="${o.id}" data-price="${o.price}"> ${esc(o.name)}${o.price ? ` <span>+${money(o.price)}</span>` : ''}</label>`).join('')}</fieldset>`).join('');
    body.innerHTML = `${media}<div class="ws-modal-body"><h2 id="ws-item-title" class="ws-h text-2xl font-bold">${esc(data.name)}</h2>
        ${data.about ? `<p class="mt-2 opacity-85">${esc(data.about)}</p>` : ''}${data.tags.length ? `<p class="ws-tags mt-2">${data.tags.map((t) => `<span class="ws-tag">${esc(t)}</span>`).join('')}</p>` : ''}
        ${data.note ? `<p class="mt-2 text-sm italic">${esc(data.note)}</p>` : ''}
        <form class="mt-4 grid gap-4" data-item-form>${sizes}${groups}
        <p class="ws-error" data-item-error role="alert" hidden></p>
        <div class="flex items-center gap-3"><label><span class="sr-only">Quantity</span><input type="number" name="quantity" value="1" min="1" max="20" class="ws-input w-20"></label>
        <button type="submit" class="ws-btn ws-btn-solid flex-1">Add · <span data-item-price>${money(data.price)}</span></button></div></form></div>`;
    if (data.glb) import('@google/model-viewer');
    const form = body.querySelector('[data-item-form]');
    const price = () => {
        const size = form.querySelector('input[name="variation"]:checked');
        let unit = size ? Number(size.dataset.price) : data.price;
        form.querySelectorAll('fieldset[data-max] input:checked').forEach((i) => (unit += Number(i.dataset.price)));
        form.querySelector('[data-item-price]').textContent = money(unit * Math.max(1, Number(form.quantity.value) || 1));
    };
    form.addEventListener('change', (e) => {
        const set = e.target.closest('fieldset[data-max]');
        if (set && e.target.type === 'checkbox' && set.querySelectorAll('input:checked').length > Number(set.dataset.max)) e.target.checked = false;
        price();
    });
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        for (const set of form.querySelectorAll('fieldset[data-min]')) {
            if (set.querySelectorAll('input:checked').length < Number(set.dataset.min)) {
                const err = form.querySelector('[data-item-error]');
                err.hidden = false;
                err.textContent = `Please choose at least ${set.dataset.min}: ${set.querySelector('legend').firstChild.textContent.trim()}.`;
                set.querySelector('input')?.focus();
                return;
            }
        }
        const addons = [...form.querySelectorAll('fieldset[data-max] input:checked')].map((i) => Number(i.value));
        const variation = form.querySelector('input[name="variation"]:checked')?.value;
        const res = await addToCart({ item: data.id, addons, variation: variation ? Number(variation) : null, quantity: Number(form.quantity.value) || 1 }, trigger);
        if (res) dialog.close();
    });
    dialog.showModal();
    dialog.addEventListener('close', () => trigger?.focus(), { once: true });
    return true;
}

document.addEventListener('click', (e) => {
    const link = e.target.closest('[data-open-item]');
    if (!link || e.metaKey || e.ctrlKey) return;
    // Inside a clickable card, its own buttons and forms keep their job.
    const control = e.target.closest('button, a, input, select, form, label');
    if (control && control !== link && link.contains(control) && !control.hasAttribute('data-open-item')) return;
    try {
        if (openItem(JSON.parse(link.dataset.openItem), link)) e.preventDefault();
    } catch {
        /* falls back to the order page link */
    }
});

// Menu filter chips: filter in place (the links still work without JavaScript).
document.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-filters] [data-filter]');
    if (!chip) return;
    e.preventDefault();
    const bar = chip.closest('[data-filters]');
    if (chip.dataset.filter === '') bar.querySelectorAll('[data-filter]').forEach((c) => c.classList.remove('is-active'));
    else chip.classList.toggle('is-active');
    const on = [...bar.querySelectorAll('[data-filter].is-active')].map((c) => c.dataset.filter).filter(Boolean);
    bar.querySelector('[data-filter=""]').classList.toggle('is-active', on.length === 0);
    bar.querySelectorAll('[data-filter]').forEach((c) => c.setAttribute('aria-current', c.classList.contains('is-active') ? 'true' : 'false'));
    const section = bar.closest('section');
    let shown = 0;
    section.querySelectorAll('.ws-item').forEach((item) => {
        const tags = item.dataset.tags.split(' ');
        const spice = Number(item.dataset.spice);
        const ok = on.every((f) => (f === 'no-nuts' ? !tags.includes('has-nuts') : f === 'no-dairy' ? !tags.includes('has-dairy') : f === 'mild' ? spice <= 1 : f === 'hot' ? spice >= 2 : tags.includes(f)));
        item.hidden = !ok;
        shown += ok ? 1 : 0;
    });
    section.querySelectorAll('.ws-menu-group').forEach((g) => (g.hidden = !g.querySelector('.ws-item:not([hidden])')));
    const empty = section.querySelector('[data-filter-empty]');
    if (empty) empty.hidden = shown > 0;
    history.replaceState(null, '', on.length ? `?diet=${on.join(',')}#menu` : `${location.pathname}#menu`);
});

// "Make it a meal": the sheet appears after adding an item that has a meal add-on.
let upsellFor = null;
window.addEventListener('ws:added', (e) => {
    const sheet = document.querySelector('[data-upsell]');
    if (!sheet || !e.detail.upsell) return;
    upsellFor = e.detail;
    sheet.querySelector('[data-upsell-text]').textContent = `${e.detail.upsell.name} for +${e.detail.upsell.price}`;
    sheet.hidden = false;
    sheet.querySelector('[data-upsell-yes]').focus();
});
document.addEventListener('click', async (e) => {
    const sheet = document.querySelector('[data-upsell]');
    if (!sheet || sheet.hidden) return;
    if (e.target.closest('[data-upsell-yes]') && upsellFor) {
        const data = await post(shop().addonUrl.replace('__LINE__', upsellFor.line), { addon: upsellFor.upsell.addon }).catch(() => null);
        if (data) {
            updateCart(data);
            announce('Meal added ✓');
        }
        sheet.hidden = true;
    } else if (e.target.closest('[data-upsell-no]')) {
        sheet.hidden = true;
    }
});
document.addEventListener('keydown', (e) => {
    const sheet = document.querySelector('[data-upsell]');
    if (e.key === 'Escape' && sheet && !sheet.hidden) sheet.hidden = true;
});

// Reorder: shown only on a device that ordered here before.
try {
    if (localStorage.getItem('ws-usual')) document.querySelectorAll('[data-reorder]').forEach((el) => (el.hidden = false));
} catch {
    /* storage blocked */
}
document.addEventListener('submit', async (e) => {
    const form = e.target.closest('[data-reorder-form]');
    if (!form) return;
    e.preventDefault();
    const data = await post(form.action, {}).catch(() => null);
    if (data) {
        updateCart(data);
        announce('Your usual is in the cart ✓');
    }
});

// AI concierge.
const concierge = document.getElementById('ws-concierge');
if (concierge) {
    const log = concierge.querySelector('[data-concierge-log]');
    const ask = async (message) => {
        log.insertAdjacentHTML('beforeend', `<p class="ws-bubble is-me">${esc(message)}</p><p class="ws-bubble" data-wait>…</p>`);
        let data;
        try {
            const res = await fetch(shop().concierge, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ message }) });
            data = res.ok ? await res.json() : { message: res.status === 429 ? 'That is a lot of questions! Please try again a little later.' : 'Sorry, I could not answer that.', items: [] };
        } catch {
            data = { message: 'Sorry, I could not answer that.', items: [] };
        }
        log.querySelector('[data-wait]')?.remove();
        log.insertAdjacentHTML('beforeend', `<p class="ws-bubble">${esc(data.message)}</p><div class="ws-recos">${(data.items || []).map((i) => `<div class="ws-reco">${i.image ? `<img src="${esc(i.image)}" alt="${esc(i.name)}" loading="lazy">` : ''}<div><strong>${esc(i.name)}</strong><span>${esc(i.price)}</span></div>${i.choose ? `<a class="ws-btn ws-btn-solid" href="${esc(i.choose)}">Choose</a>` : `<button type="button" class="ws-btn ws-btn-solid" data-reco="${i.id}" aria-label="Add ${esc(i.name)} to cart">Add</button>`}</div>`).join('')}</div>`);
        log.scrollTop = log.scrollHeight;
    };
    document.querySelectorAll('[data-concierge-open]').forEach((b) => b.addEventListener('click', () => {
        concierge.showModal();
        concierge.querySelector('input').focus();
    }));
    concierge.addEventListener('click', (e) => {
        const chip = e.target.closest('[data-concierge-chip]');
        if (chip) ask(chip.textContent.trim());
        const add = e.target.closest('[data-reco]');
        if (add) addToCart({ item: Number(add.dataset.reco) }, add);
    });
    concierge.querySelector('[data-concierge-form]').addEventListener('submit', (e) => {
        e.preventDefault();
        const input = e.target.message;
        if (input.value.trim()) ask(input.value.trim());
        input.value = '';
    });
}

// 3D tilt on hover (CSS perspective), max 6°.
if (!reduced()) {
    document.addEventListener('pointermove', (e) => {
        const card = e.target.closest?.('.ws-tilt');
        if (!card || e.pointerType !== 'mouse') return;
        const r = card.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - 0.5;
        const y = (e.clientY - r.top) / r.height - 0.5;
        card.style.transform = `perspective(900px) rotateY(${x * 12}deg) rotateX(${-y * 12}deg) translateY(-6px)`;
    });
    document.addEventListener('pointerout', (e) => {
        const card = e.target.closest?.('.ws-tilt');
        if (card && !card.contains(e.relatedTarget)) card.style.transform = '';
    });
}

// Sections fade up once (16 px, 300 ms) when they come into view; never with reduced motion.
if (!reduced() && 'IntersectionObserver' in window) {
    document.documentElement.classList.add('ws-js');
    const io = new IntersectionObserver((entries) => entries.forEach((en) => {
        if (en.isIntersecting) {
            en.target.classList.add('is-in');
            io.unobserve(en.target);
        }
    }), { rootMargin: '0px 0px -5% 0px' });
    document.querySelectorAll('.ws-reveal').forEach((el) => io.observe(el));
}

// 3D hero after first paint, only when enabled and the device can take it.
const startScenes = () => import('./three/scene-loader.js').then((m) => m.initScenes());
if (document.querySelector('[data-scene][data-enabled="1"]')) {
    if (document.readyState === 'complete') startScenes();
    else addEventListener('load', startScenes, { once: true });
}
