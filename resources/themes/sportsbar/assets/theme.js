import '../../../js/website.js';

/* Sports Bar & Grill. Two jobs only: keep the hero video off the connections that should not pay
   for it, and keep the "on now" badges honest as the evening rolls over. Everything else is CSS. */

const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * The hero video loads only on a wide screen, with motion allowed and no data-saver hint. On a phone
 * (and whenever a visitor opts out) the poster image is all that is ever fetched: the <video> has no
 * src until this decides to give it one, so a mobile visit downloads nothing.
 */
const hero = document.querySelector('[data-sb-video]');
if (hero) {
    const video = hero.querySelector('video');
    const button = hero.querySelector('[data-sb-videobtn]');
    const source = video?.dataset.src ?? '';
    const saving = navigator.connection?.saveData === true || /2g/.test(navigator.connection?.effectiveType ?? '');
    const allowed = () => source !== '' && !saving && !reduced() && matchMedia('(min-width: 768px)').matches;

    const play = () => {
        if (!video) return;
        if (!video.src) {
            video.src = source;
            video.load();
        }
        video.play().then(() => hero.dataset.sbVideo = 'playing').catch(() => hero.dataset.sbVideo = 'paused');
    };

    const pause = () => {
        video?.pause();
        hero.dataset.sbVideo = 'paused';
    };

    if (allowed()) {
        play();
    } else {
        hero.dataset.sbVideo = 'off';
        button?.setAttribute('hidden', '');
    }

    button?.addEventListener('click', () => {
        if (hero.dataset.sbVideo === 'playing') {
            pause();
        } else {
            play();
        }
        button.setAttribute('aria-pressed', String(hero.dataset.sbVideo !== 'playing'));
    });

    // A background video has nothing to say while the tab is hidden.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            video?.pause();
        } else if (hero.dataset.sbVideo === 'playing') {
            video?.play().catch(() => pause());
        }
    });
}

/**
 * Specials and events carry the server's verdict, which was right when the page was rendered — and
 * these pages are cached HTML, so "right then" can be hours ago. Each row also carries its own
 * window, so the badge is re-decided here every minute against the restaurant's local clock.
 */
const timed = [...document.querySelectorAll('[data-sb-window]')];
if (timed.length > 0) {
    const minutes = (hhmm) => {
        const [h, m] = hhmm.split(':').map(Number);
        return h * 60 + m;
    };

    const inWindow = (start, end, days, day, clock) => {
        const onDay = (d) => days.length === 0 || days.includes(d);
        if (start === '' || end === '' || start === end) return onDay(day);
        const [from, to, at] = [minutes(start), minutes(end), clock];
        if (to > from) return onDay(day) && at >= from && at < to;
        // Past midnight: tonight after the start, or the small hours of a window that began yesterday.
        return (onDay(day) && at >= from) || (onDay(day === 1 ? 7 : day - 1) && at < to);
    };

    const update = () => {
        for (const row of timed) {
            const zone = row.dataset.sbZone || undefined;
            // The restaurant's own wall clock, whatever the visitor's device says.
            const parts = new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', weekday: 'short', hour12: false })
                .formatToParts(new Date());
            const get = (type) => parts.find((p) => p.type === type)?.value ?? '';
            const day = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(get('weekday')) + 1;
            const clock = Number(get('hour')) * 60 + Number(get('minute'));
            const days = (row.dataset.sbDays || '').split(',').filter(Boolean).map(Number);
            // An event is highlighted for the whole of its day; a special only inside its time window.
            const on = day > 0 && (row.dataset.sbWindow === 'event'
                ? (days.length === 0 || days.includes(day))
                : inWindow(row.dataset.sbStart || '', row.dataset.sbEnd || '', days, day, clock));

            row.classList.toggle(row.dataset.sbWindow === 'event' ? 'is-today' : 'is-now', on);
            // An event with no days runs every night, so "Tonight" would be true and meaningless.
            if (row.dataset.sbWindow === 'event' && days.length === 0) continue;
            row.querySelector('[data-sb-live]')?.toggleAttribute('hidden', !on);
        }
    };

    update();
    setInterval(update, 60000);
}
