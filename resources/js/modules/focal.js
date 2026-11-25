const clamp = (value) => Math.min(100, Math.max(0, Math.round(value)));
const set = (editor, x, y) => {
    const point = editor.querySelector('button');
    point.style.left = `${x}%`;
    point.style.top = `${y}%`;
    point.setAttribute('aria-valuetext', editor.dataset.value.replace(':x', x).replace(':y', y));
    editor.dataset.x = x;
    editor.dataset.y = y;
    const scope = editor.closest('[data-focal-scope]');
    scope.querySelector('[name="focal[x]"]').value = x;
    scope.querySelector('[name="focal[y]"]').value = y;
    scope.querySelectorAll('[data-focal-preview] img').forEach((image) => (image.style.objectPosition = `${x}% ${y}%`));
};
const follow = (editor, event) => {
    const box = editor.getBoundingClientRect();
    set(editor, clamp(((event.clientX - box.left) / box.width) * 100), clamp(((event.clientY - box.top) / box.height) * 100));
};

document.addEventListener('pointerdown', (event) => {
    const editor = event.target.closest('[data-focal]');
    if (!editor) return;
    event.preventDefault();
    follow(editor, event);
    editor.querySelector('button').focus();
    const move = (next) => follow(editor, next);
    addEventListener('pointermove', move);
    addEventListener('pointerup', () => removeEventListener('pointermove', move), { once: true });
});

document.addEventListener('keydown', (event) => {
    const editor = event.target.closest?.('[data-focal]');
    const step = event.shiftKey ? 10 : 2;
    const by = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];
    if (!editor || !by) return;
    event.preventDefault();
    set(editor, clamp(Number(editor.dataset.x) + by[0]), clamp(Number(editor.dataset.y) + by[1]));
});
