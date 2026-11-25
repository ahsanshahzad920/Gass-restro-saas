// Native <dialog>: the browser traps focus, closes on Escape and restores focus.
document.addEventListener('click', (event) => {
    const open = event.target.closest('[data-dialog-open]');
    if (open) {
        document.getElementById(open.dataset.dialogOpen)?.showModal();
        return;
    }
    const close = event.target.closest('[data-dialog-close]');
    if (close) {
        close.closest('dialog')?.close();
        return;
    }
    if (event.target instanceof HTMLDialogElement && event.target.hasAttribute('data-dismissable')) {
        const box = event.target.getBoundingClientRect();
        const inside = event.clientX >= box.left && event.clientX <= box.right && event.clientY >= box.top && event.clientY <= box.bottom;
        if (!inside) event.target.close();
    }
});
