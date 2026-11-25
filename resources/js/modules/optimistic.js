import { toast } from './toast';

// For actions that can safely be shown as done before the server agrees. If it does not, the
// screen goes back to how it was and says so.
document.addEventListener('submit', async (event) => {
    const form = event.target.closest('form[data-optimistic]');
    if (!form) return;
    event.preventDefault();
    if (form.dataset.sending) return;
    form.dataset.sending = '1';

    const button = event.submitter ?? form.querySelector('[type=submit]');
    const before = button.textContent;
    button.textContent = form.dataset.optimistic;
    button.setAttribute('aria-disabled', 'true');
    try {
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(String(response.status));
    } catch {
        button.textContent = before;
        toast(form.dataset.failed, { tone: 'danger' });
    } finally {
        button.removeAttribute('aria-disabled');
        delete form.dataset.sending;
    }
});
