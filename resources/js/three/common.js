// Helpers shared by the three hero scenes.
import * as THREE from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

/** Antialiased, ACES tone-mapped renderer (pixel ratio ≤ 2) and a scene lit by a soft studio environment. */
export function setup(canvas, { exposure = 1 } = {}) {
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = exposure;
    const scene = new THREE.Scene();
    const pmrem = new THREE.PMREMGenerator(renderer);
    scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    pmrem.dispose();
    return { renderer, scene };
}

/** A soft round contact shadow under the object (a blurred radial texture, cheaper than shadow maps). */
export function contactShadow(radius = 2, opacity = 0.45) {
    const c = document.createElement('canvas');
    c.width = c.height = 128;
    const g = c.getContext('2d');
    const grad = g.createRadialGradient(64, 64, 4, 64, 64, 64);
    grad.addColorStop(0, `rgba(0,0,0,${opacity})`);
    grad.addColorStop(0.55, `rgba(0,0,0,${opacity * 0.45})`);
    grad.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = grad;
    g.fillRect(0, 0, 128, 128);
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(radius * 2, radius * 2), new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(c), transparent: true, depthWrite: false }));
    mesh.rotation.x = -Math.PI / 2;
    return mesh;
}

/**
 * A professional model at /3d/{theme}.glb replaces the procedural one when it exists.
 * Resolves to a centred, size-normalised Object3D, or null.
 */
export async function tryGlb(theme, size = 3) {
    try {
        const head = await fetch(`/3d/${theme}.glb`, { method: 'HEAD' });
        if (!head.ok) return null;
        const { GLTFLoader } = await import('three/examples/jsm/loaders/GLTFLoader.js');
        const gltf = await new GLTFLoader().loadAsync(`/3d/${theme}.glb`);
        const model = gltf.scene;
        const box = new THREE.Box3().setFromObject(model);
        const dims = box.getSize(new THREE.Vector3());
        model.scale.setScalar(size / Math.max(dims.x, dims.y, dims.z));
        const centre = new THREE.Box3().setFromObject(model).getCenter(new THREE.Vector3());
        model.position.sub(centre);
        model.position.y += (dims.y * model.scale.y) / 2;
        return model;
    } catch {
        return null;
    }
}

/** Renders only while the hero is on screen and the tab is visible; keeps the canvas sized. */
export function animateWhileVisible(host, renderer, camera, scene, step, onResize) {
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
        onResize?.(w, h);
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

/** Visible world size at depth 0 for a perspective camera. */
export function viewSize(camera) {
    const h = 2 * Math.tan(THREE.MathUtils.degToRad(camera.fov / 2)) * camera.position.length();
    return { w: h * camera.aspect, h };
}
