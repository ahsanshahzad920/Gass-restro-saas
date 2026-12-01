// Helpers shared by the three hero scenes.
import * as THREE from 'three';

/** Renders only while the hero is on screen and the tab is visible; keeps the canvas sized. */
export function animateWhileVisible(host, renderer, camera, scene, step) {
    const clock = new THREE.Clock();
    let visible = true;
    let frame = 0;
    const resize = () => {
        const w = host.clientWidth;
        const h = host.clientHeight;
        if (!w || !h) return;
        renderer.setSize(w, h, false);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
    };
    const loop = () => {
        frame = requestAnimationFrame(loop);
        const dt = Math.min(clock.getDelta(), 0.05);
        step(clock.elapsedTime, dt);
        renderer.render(scene, camera);
    };
    const start = () => {
        if (!frame && visible && !document.hidden) {
            clock.getDelta();
            loop();
        }
    };
    const stop = () => {
        cancelAnimationFrame(frame);
        frame = 0;
    };
    new ResizeObserver(resize).observe(host);
    new IntersectionObserver((e) => {
        visible = e[0].isIntersecting;
        visible ? start() : stop();
    }).observe(host);
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    renderer.domElement.addEventListener('webglcontextlost', () => {
        stop();
        host.classList.remove('has-3d');
    });
    resize();
    start();
}

/** Pointer / touch parallax, eased, limited to ±max degrees. */
export function tiltFromPointer(host, maxDeg) {
    const max = THREE.MathUtils.degToRad(maxDeg);
    const target = { x: 0, y: 0 };
    const tilt = { x: 0, y: 0 };
    host.addEventListener('pointermove', (e) => {
        const r = host.getBoundingClientRect();
        target.x = ((e.clientX - r.left) / r.width - 0.5) * 2 * max;
        target.y = ((e.clientY - r.top) / r.height - 0.5) * 2 * max;
    });
    host.addEventListener('pointerleave', () => {
        target.x = 0;
        target.y = 0;
    });
    const ease = () => {
        tilt.x += (target.x - tilt.x) * 0.06;
        tilt.y += (target.y - tilt.y) * 0.06;
        requestAnimationFrame(ease);
    };
    ease();
    return tilt;
}

/** A soft round puff for steam. */
export function steamTexture() {
    const c = document.createElement('canvas');
    c.width = c.height = 64;
    const g = c.getContext('2d');
    const grad = g.createRadialGradient(32, 32, 2, 32, 32, 32);
    grad.addColorStop(0, 'rgba(255,255,255,0.9)');
    grad.addColorStop(1, 'rgba(255,255,255,0)');
    g.fillStyle = grad;
    g.fillRect(0, 0, 64, 64);
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

/** How far the page has scrolled through the hero, 0 to 1. */
export function heroProgress(host) {
    const r = host.closest('section')?.getBoundingClientRect() ?? host.getBoundingClientRect();
    return THREE.MathUtils.clamp(-r.top / Math.max(1, r.height * 0.8), 0, 1);
}
