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

// Build your own: steps, live preview colours and live price.
const FLAVOURS = { strawberry: '#FF8FB1', pistachio: '#A8D88F', chocolate: '#6B3A2A', mango: '#FFB547', vanilla: '#FFF1C9', sorbet: '#FFB547' };
window.wsBuilder = (item) => ({
    item,
    // Required steps start with their first option, so the preview shows a real treat at once.
    chosen: Object.fromEntries(item.groups.map((g) => [g.id, g.min > 0 ? g.options.slice(0, g.min).map((o) => o.id) : []])),
    error: '',
    picked(g, o) {
        return this.chosen[g.id].includes(o.id);
    },
    toggle(g, o) {
        const list = this.chosen[g.id];
        if (g.max === 1) this.chosen[g.id] = [o.id];
        else if (list.includes(o.id)) this.chosen[g.id] = list.filter((id) => id !== o.id);
        else if (list.length < g.max) list.push(o.id);
        this.error = '';
    },
    option(groupWord) {
        const g = this.item.groups.find((x) => x.name.toLowerCase().includes(groupWord));
        return g ? g.options.filter((o) => this.chosen[g.id].includes(o.id)) : [];
    },
    get base() {
        const name = (this.option('base')[0]?.name || 'cup').toLowerCase();
        return name.includes('cone') ? 'cone' : name.includes('waffle') ? 'waffle' : 'cup';
    },
    get scoopColors() {
        return this.option('scoop').map((o) => FLAVOURS[Object.keys(FLAVOURS).find((k) => o.name.toLowerCase().includes(k))] || '#FFD6E4');
    },
    get sauce() {
        return this.option('sauce').length > 0;
    },
    get toppingDots() {
        return Array.from({ length: this.option('topping').length * 5 }, (_, i) => i + 1);
    },
    get total() {
        let sum = this.item.price;
        this.item.groups.forEach((g) => g.options.forEach((o) => this.chosen[g.id].includes(o.id) && (sum += o.price)));
        return window.wsMoney ? window.wsMoney(sum) : sum;
    },
    async add() {
        const missing = this.item.groups.find((g) => this.chosen[g.id].length < g.min);
        if (missing) {
            this.error = `Please choose ${missing.name.toLowerCase()}.`;
            return;
        }
        await window.wsAddToCart({ item: this.item.id, addons: Object.values(this.chosen).flat() }, this.$el.querySelector('button[type=submit]'));
    },
});

// The 3D cone reports its flavour colour; the page background tint follows.
window.addEventListener('ws:flavour', (e) => document.documentElement.style.setProperty('--ws-tint', e.detail));
