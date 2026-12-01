// Fast-food hero: a burger built from separate layers (bun, seeds, cheese with a melting drip, patty,
// lettuce, tomato, bottom bun). It starts "exploded"; scrolling through the hero drops the layers into
// a stack with a small bounce. Red and yellow rim lights on a dark stage.
import * as THREE from 'three';
import { animateWhileVisible, heroProgress, tiltFromPointer } from './common.js';

const mat = (color, rough = 0.6, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: rough, ...extra });

export function mount(canvas, host) {
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.75));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 60);
    camera.position.set(0, 1.4, 11);
    camera.lookAt(0, 0.6, 0);

    scene.add(new THREE.HemisphereLight(0xfff1d6, 0x1a0d08, 0.7));
    const key = new THREE.DirectionalLight(0xffffff, 1.6);
    key.position.set(2, 5, 6);
    scene.add(key);
    const red = new THREE.DirectionalLight(0xff3b1f, 3.2);
    red.position.set(-5, 2, -3);
    scene.add(red);
    const yellow = new THREE.DirectionalLight(0xffc21a, 2.6);
    yellow.position.set(5, 1, -3);
    scene.add(yellow);

    const burger = new THREE.Group();
    scene.add(burger);
    const layers = [];
    const add = (mesh, restY) => {
        mesh.userData.restY = restY;
        burger.add(mesh);
        layers.push(mesh);
        return mesh;
    };

    // Bottom up: bun, patty, cheese, lettuce, tomato, patty, cheese, top bun.
    add(new THREE.Mesh(new THREE.CylinderGeometry(1.75, 1.6, 0.45, 40), mat(0xd08a3c, 0.55)), 0);
    add(new THREE.Mesh(new THREE.CylinderGeometry(1.8, 1.8, 0.4, 40), mat(0x4a2615, 0.85, { flatShading: true })), 0.45);
    const cheese = add(new THREE.Mesh(new THREE.BoxGeometry(3.3, 0.08, 3.3), mat(0xffb81c, 0.35)), 0.7);
    cheese.rotation.y = Math.PI / 4;
    // Cheese melt drips hanging from the corners.
    [0, 1, 2, 3].forEach((i) => {
        const drip = new THREE.Mesh(new THREE.CapsuleGeometry(0.11, 0.32, 4, 8), mat(0xffb81c, 0.35));
        const a = i * (Math.PI / 2);
        drip.position.set(Math.cos(a) * 2.25, -0.2, Math.sin(a) * 2.25);
        cheese.add(drip);
    });
    const lettuce = add(new THREE.Mesh(new THREE.TorusGeometry(1.55, 0.22, 8, 28), mat(0x4caf50, 0.7, { flatShading: true })), 0.95);
    lettuce.rotation.x = Math.PI / 2;
    add(new THREE.Mesh(new THREE.CylinderGeometry(1.5, 1.5, 0.18, 32), mat(0xd7263d, 0.45)), 1.2);
    add(new THREE.Mesh(new THREE.CylinderGeometry(1.8, 1.8, 0.4, 40), mat(0x4a2615, 0.85, { flatShading: true })), 1.5);
    add(new THREE.Mesh(new THREE.BoxGeometry(3.3, 0.08, 3.3), mat(0xffb81c, 0.35)), 1.75).rotation.y = Math.PI / 4;
    const top = add(new THREE.Mesh(new THREE.SphereGeometry(1.8, 40, 20, 0, Math.PI * 2, 0, Math.PI / 2), mat(0xd9913f, 0.5)), 1.82);
    top.scale.y = 0.62;
    // Sesame seeds on the top bun.
    const seeds = new THREE.InstancedMesh(new THREE.CapsuleGeometry(0.035, 0.08, 3, 6), mat(0xfff3d6, 0.5), 40);
    const d = new THREE.Object3D();
    for (let i = 0; i < 40; i++) {
        const theta = Math.random() * Math.PI * 2;
        const phi = Math.random() * 1.2;
        d.position.set(Math.sin(phi) * Math.cos(theta) * 1.8, Math.cos(phi) * 1.8, Math.sin(phi) * Math.sin(theta) * 1.8);
        d.lookAt(0, 0, 0);
        d.updateMatrix();
        seeds.setMatrixAt(i, d.matrix);
    }
    top.add(seeds);

    burger.position.y = -1.2;
    const tilt = tiltFromPointer(host, 8);
    // Ease out with a small overshoot (bounce) as the layers land.
    const land = (x) => (x >= 1 ? 1 : 1 + 2.2 * (x - 1) ** 3 + 1.2 * (x - 1) ** 2);

    animateWhileVisible(host, renderer, camera, scene, (t, dt) => {
        const p = land(Math.min(1, heroProgress(host) * 1.6));
        layers.forEach((layer, i) => {
            const explode = (1 - p) * (i * 0.55);
            layer.position.y = layer.userData.restY + explode;
        });
        burger.rotation.y += 0.3 * dt;
        burger.rotation.x = 0.15 + tilt.y;
        burger.rotation.z = -tilt.x * 0.5;
    });
}
