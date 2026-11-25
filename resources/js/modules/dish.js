// Used on public sites. No framework, so it stays small on slow connections.
const money = (minor, { currency, locale, exponent, plainWhole }) => {
    const unit = 10 ** exponent;
    const digits = plainWhole && minor % unit === 0 ? 0 : exponent;
    return new Intl.NumberFormat(locale, { style: 'currency', currency, minimumFractionDigits: digits, maximumFractionDigits: digits }).format(minor / unit);
};

const update = (dish, change = 0) => {
    const output = dish.querySelector('output');
    if (!output) return;
    const quantity = Math.min(99, Math.max(1, Number(output.value) + change));
    const size = dish.querySelector('[data-size]:checked') ?? dish.querySelector('[data-size]');
    const extras = [...dish.querySelectorAll('[data-extra]:checked')].reduce((sum, box) => sum + Number(box.dataset.extra), 0);
    output.value = quantity;
    dish.querySelector('[data-step="-1"]').disabled = quantity === 1;
    dish.querySelector('[data-total]').textContent = money((Number(size.dataset.size) + extras) * quantity, JSON.parse(dish.dataset.money));
};

document.addEventListener('click', (event) => {
    const step = event.target.closest('.dish [data-step]');
    if (step) update(step.closest('.dish'), Number(step.dataset.step));
});
document.addEventListener('change', (event) => {
    const dish = event.target.closest('.dish');
    if (dish) update(dish);
});

// A photo that fails to load is removed together with its plate.
const lost = (image) => {
    const dish = image.closest?.('.dish');
    if (!dish) return;
    dish.querySelector('.dish-plate, .dish-photo')?.remove();
    dish.classList.remove('dish-plated');
};
document.addEventListener('error', (event) => event.target instanceof HTMLImageElement && lost(event.target), true);
document.querySelectorAll('.dish img').forEach((image) => image.complete && image.naturalWidth === 0 && lost(image));
