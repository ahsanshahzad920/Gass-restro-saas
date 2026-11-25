const root = document.documentElement;
const store = {
    get: (key) => {
        try {
            return localStorage.getItem(key);
        } catch {
            return null;
        }
    },
    set: (key, value) => {
        try {
            localStorage.setItem(key, value);
        } catch {
            // Private windows may refuse storage. The choice then lasts for this page only.
        }
    },
};

const apply = (group, value) => {
    if (group === 'theme') root.dataset.theme = value;
    if (group === 'dir') {
        root.dir = value;
        root.lang = value === 'rtl' ? 'ur' : 'en';
    }
    document.querySelectorAll(`[data-set="${group}"]`).forEach((button) => button.setAttribute('aria-pressed', String(button.value === value)));
};

const initial = {
    theme: store.get('sg-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'),
    dir: store.get('sg-dir') ?? 'ltr',
};

Object.entries(initial).forEach(([group, value]) => apply(group, value));

document.querySelectorAll('[data-set]').forEach((button) =>
    button.addEventListener('click', () => {
        apply(button.dataset.set, button.value);
        store.set(`sg-${button.dataset.set}`, button.value);
    }),
);

document.querySelectorAll('.dish').forEach((dish) => {
    const output = dish.querySelector('output');
    const total = dish.querySelector('[data-total]');
    const update = (change) => {
        const quantity = Math.min(20, Math.max(1, Number(output.value) + change));
        const price = Number(dish.querySelector('input[type=radio]:checked').value);
        output.value = quantity;
        dish.querySelector('[data-step="-1"]').disabled = quantity === 1;
        total.textContent = `$${((price * quantity) / 100).toFixed(2)}`;
    };
    dish.querySelectorAll('[data-step]').forEach((button) => button.addEventListener('click', () => update(Number(button.dataset.step))));
    dish.querySelectorAll('input[type=radio]').forEach((input) => input.addEventListener('change', () => update(0)));
    update(0);
});
