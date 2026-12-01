// Spice & Heritage hero: a low-poly copper handi on a dark stone plate, spice particles drifting up,
// soft steam, warm key light and a rim light. Slow auto-rotate (0.15 rad/s), pointer tilt up to 8°.
import * as THREE from 'three';
import { animateWhileVisible, steamTexture, tiltFromPointer } from './common.js';

export function mount(canvas, host) {
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.75));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(32, 1, 0.1, 50);
    camera.position.set(0, 2.1, 7.2);
    camera.lookAt(0, 0.6, 0);

    // Lights: warm key, saffron rim from behind, soft fill.
    scene.add(new THREE.HemisphereLight(0xffe7c4, 0x2a1a12, 0.55));
    const key = new THREE.DirectionalLight(0xffd29a, 2.2);
    key.position.set(3, 5, 4);
    scene.add(key);
    const rim = new THREE.DirectionalLight(0xff8a3d, 2.6);
    rim.position.set(-3, 2.5, -4);
    scene.add(rim);

    const group = new THREE.Group();
    scene.add(group);

    // Stone plate.
    const plate = new THREE.Mesh(new THREE.CylinderGeometry(2.1, 2.25, 0.22, 48), new THREE.MeshStandardMaterial({ color: 0x2b2826, roughness: 0.92, metalness: 0.05, flatShading: true }));
    plate.position.y = -0.11;
    group.add(plate);

    // Handi: a lathe profile (wide belly, narrow neck, rolled rim) in hammered copper.
    const profile = [[0, 0], [0.9, 0.02], [1.35, 0.35], [1.48, 0.8], [1.38, 1.2], [1.05, 1.5], [0.95, 1.62], [1.08, 1.7], [1.12, 1.78], [1.0, 1.8]]
        .map(([x, y]) => new THREE.Vector2(x, y));
    const copper = new THREE.MeshStandardMaterial({ color: 0xb87333, metalness: 0.92, roughness: 0.32, flatShading: true });
    const pot = new THREE.Mesh(new THREE.LatheGeometry(profile, 28), copper);
    group.add(pot);
    // Curry surface inside the neck.
    const curry = new THREE.Mesh(new THREE.CircleGeometry(0.98, 28), new THREE.MeshStandardMaterial({ color: 0xa8461a, roughness: 0.6 }));
    curry.rotation.x = -Math.PI / 2;
    curry.position.y = 1.66;
    group.add(curry);
    // Two side handles.
    [-1, 1].forEach((side) => {
        const handle = new THREE.Mesh(new THREE.TorusGeometry(0.22, 0.05, 8, 16, Math.PI), copper);
        handle.position.set(side * 1.42, 1.25, 0);
        handle.rotation.set(0, side * Math.PI / 2, Math.PI / 2);
        group.add(handle);
    });

    // Spice particles: saffron, chilli red and cardamom green, drifting upward.
    const count = 80;
    const positions = new Float32Array(count * 3);
    const colors = new Float32Array(count * 3);
    const speeds = new Float32Array(count);
    const palette = [new THREE.Color(0xf4a300), new THREE.Color(0xc8261b), new THREE.Color(0x6f8f2f)];
    const reset = (i, anywhere) => {
        positions[i * 3] = (Math.random() - 0.5) * 4.2;
        positions[i * 3 + 1] = anywhere ? Math.random() * 3.5 : -0.2;
        positions[i * 3 + 2] = (Math.random() - 0.5) * 3;
        speeds[i] = 0.12 + Math.random() * 0.25;
    };
    for (let i = 0; i < count; i++) {
        reset(i, true);
        palette[i % 3].toArray(colors, i * 3);
    }
    const particles = new THREE.Points(
        new THREE.BufferGeometry().setAttribute('position', new THREE.BufferAttribute(positions, 3)).setAttribute('color', new THREE.BufferAttribute(colors, 3)),
        new THREE.PointsMaterial({ size: 0.07, vertexColors: true, transparent: true, opacity: 0.9, depthWrite: false }),
    );
    scene.add(particles);

    // Steam: a few soft sprites rising from the pot and fading.
    const steamMat = new THREE.SpriteMaterial({ map: steamTexture(), transparent: true, depthWrite: false, opacity: 0.0 });
    const steam = Array.from({ length: 6 }, (_, i) => {
        const s = new THREE.Sprite(steamMat.clone());
        s.userData.phase = i / 6;
        group.add(s);
        return s;
    });

    const tilt = tiltFromPointer(host, 8);

    animateWhileVisible(host, renderer, camera, scene, (t, dt) => {
        group.rotation.y += 0.15 * dt;
        group.rotation.x = tilt.y;
        group.rotation.z = -tilt.x * 0.5;
        const pos = particles.geometry.attributes.position;
        for (let i = 0; i < count; i++) {
            positions[i * 3 + 1] += speeds[i] * dt;
            positions[i * 3] += Math.sin(t + i) * 0.002;
            if (positions[i * 3 + 1] > 3.6) reset(i, false);
        }
        pos.needsUpdate = true;
        steam.forEach((s) => {
            const p = (t * 0.18 + s.userData.phase) % 1;
            s.position.set(Math.sin(p * 6 + s.userData.phase * 9) * 0.25, 1.8 + p * 1.8, 0);
            s.scale.setScalar(0.6 + p * 1.4);
            s.material.opacity = Math.sin(p * Math.PI) * 0.35;
        });
    });
}
