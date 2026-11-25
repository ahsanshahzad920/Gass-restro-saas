// Suggest a web address from the restaurant name until the person edits it.
const name = document.querySelector('[data-slug-source]');
const slug = document.querySelector('[data-slug-target]');

if (name && slug) {
    let edited = slug.value !== '';
    slug.addEventListener('input', () => (edited = slug.value !== ''));
    name.addEventListener('input', () => {
        if (edited) return;
        slug.value = name.value
            .normalize('NFKD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .slice(0, 50);
    });
}

document.querySelectorAll('[data-confirm]').forEach((form) =>
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    }),
);

document.querySelectorAll('[data-copy]').forEach((button) =>
    button.addEventListener('click', async () => {
        await navigator.clipboard.writeText(button.dataset.copy);
        const label = button.textContent;
        button.textContent = button.dataset.copied;
        setTimeout(() => (button.textContent = label), 1500);
    }),
);

document.querySelectorAll('form').forEach((form) =>
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        form.querySelectorAll('button[type=submit]').forEach((button) => (button.disabled = true));
    }),
);

window.addEventListener('pageshow', () => document.querySelectorAll('button[type=submit]').forEach((button) => (button.disabled = false)));
