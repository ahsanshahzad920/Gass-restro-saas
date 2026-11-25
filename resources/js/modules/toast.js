const region = () => {
    let element = document.querySelector('.toasts');
    if (!element) {
        element = document.createElement('div');
        element.className = 'toasts';
        element.setAttribute('role', 'status');
        document.body.append(element);
    }
    return element;
};

/** Problems stay until dismissed. Everything else leaves by itself, unless someone is reading it. */
export const toast = (message, { tone = 'info', action = null, seconds = 6 } = {}) => {
    const element = document.createElement('div');
    element.className = 'toast';
    element.dataset.tone = tone;
    if (tone === 'danger') element.setAttribute('role', 'alert');
    const text = document.createElement('p');
    text.textContent = message;
    element.append(text);

    const close = () => element.remove();
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = action?.label ?? document.documentElement.dataset.close ?? 'Close';
    button.addEventListener('click', () => {
        action?.run();
        close();
    });
    element.append(button);
    region().append(element);

    if (tone !== 'danger') {
        let timer = setTimeout(close, seconds * 1000);
        const hold = () => clearTimeout(timer);
        const release = () => (timer = setTimeout(close, 2500));
        element.addEventListener('mouseenter', hold);
        element.addEventListener('focusin', hold);
        element.addEventListener('mouseleave', release);
        element.addEventListener('focusout', release);
    }
    return close;
};

window.dinein = { ...window.dinein, toast };

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-toast]');
    if (trigger) toast(trigger.dataset.toast, { tone: trigger.dataset.tone });
});
