import { read, write } from './storage';

let context;

/** Two struck-bell notes made in the browser, so there is no audio file to load or license. */
export const ring = async (volume = 0.6) => {
    context ??= new AudioContext();
    if (context.state === 'suspended') await context.resume();
    const start = context.currentTime + 0.02;
    [
        [1318.5, 0],
        [987.8, 0.24],
    ].forEach(([pitch, delay]) =>
        [1, 2.01, 3.03].forEach((overtone, i) => {
            const note = context.createOscillator();
            const gain = context.createGain();
            note.frequency.value = pitch * overtone;
            gain.gain.setValueAtTime(0.0001, start + delay);
            gain.gain.exponentialRampToValueAtTime((volume * 0.5) / (i + 1) ** 1.6, start + delay + 0.012);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + delay + 1.1 / (i + 1));
            note.connect(gain).connect(context.destination);
            note.start(start + delay);
            note.stop(start + delay + 1.2);
        }),
    );
};

const soundOn = () => read('order-sound') !== 'off';
const title = document.title;

const announce = (cue) => {
    cue.hidden = false;
    delete cue.dataset.ringing;
    void cue.offsetWidth;
    cue.dataset.ringing = '';
    // The live region is always in the page, or screen readers would miss the first order.
    const live = document.querySelector('[data-order-live]');
    if (live) live.textContent = cue.dataset.say;
    document.title = `(${cue.dataset.count ?? 1}) ${title}`;
    if (soundOn()) ring().catch(() => {});
};

document.addEventListener('order:new', (event) => {
    const cue = event.target.closest?.('[data-order-cue]') ?? document.querySelector('[data-order-cue]');
    if (cue) announce(cue);
});

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-order-demo]')) document.dispatchEvent(new CustomEvent('order:new'));
    const done = event.target.closest('[data-order-seen]');
    if (done) {
        const cue = done.closest('[data-order-cue]');
        cue.hidden = true;
        delete cue.dataset.ringing;
        document.title = title;
        document.querySelector('[data-order-demo]')?.focus();
    }
});

document.addEventListener('change', (event) => {
    if (event.target.matches('[data-order-sound]')) write('order-sound', event.target.checked ? 'on' : 'off');
});
document.querySelectorAll('[data-order-sound]').forEach((box) => (box.checked = soundOn()));
