document.addEventListener('dragover', (event) => {
    const drop = event.target.closest?.('.drop');
    if (!drop) return;
    event.preventDefault();
    drop.dataset.over = '';
});
document.addEventListener('dragleave', (event) => delete event.target.closest?.('.drop')?.dataset.over);
document.addEventListener('drop', (event) => {
    const drop = event.target.closest?.('.drop');
    if (!drop) return;
    event.preventDefault();
    delete drop.dataset.over;
    const input = drop.querySelector('input');
    input.files = event.dataTransfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
});
document.addEventListener('change', (event) => {
    const drop = event.target.closest('.drop');
    if (drop) drop.querySelector('[data-drop-name]').textContent = [...event.target.files].map((file) => file.name).join(', ');
});
