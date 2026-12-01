// Loads a theme's Three.js hero only when it can help: the setting is on, the hero is in view, the
// visitor has not asked for reduced motion, the device has 4+ cores and no data saver, and WebGL
// works. Otherwise the WebP image stays. Three.js itself is only downloaded in that case.
const scenes = {
    heritage: () => import('./heritage.js'),
    dessert: () => import('./dessert.js'),
    fastfood: () => import('./fastfood.js'),
};

function capable() {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
    if ((navigator.hardwareConcurrency || 2) < 4 || navigator.connection?.saveData) return false;
    try {
        const c = document.createElement('canvas');
        return !!(c.getContext('webgl2') || c.getContext('webgl'));
    } catch {
        return false;
    }
}

export function initScenes() {
    if (!capable()) return;
    document.querySelectorAll('[data-scene][data-enabled="1"]').forEach((host) => {
        const load = scenes[host.dataset.scene];
        if (!load) return;
        const io = new IntersectionObserver((entries) => {
            if (!entries[0].isIntersecting) return;
            io.disconnect();
            const go = () => load().then(async ({ mount }) => {
                const canvas = document.createElement('canvas');
                canvas.className = 'ws-scene-canvas';
                canvas.setAttribute('aria-hidden', 'true');
                host.append(canvas);
                await mount(canvas, host);
                host.classList.add('has-3d');
            }).catch(() => host.classList.remove('has-3d'));
            'requestIdleCallback' in window ? requestIdleCallback(go, { timeout: 1500 }) : setTimeout(go, 200);
        });
        io.observe(host);
    });
}
