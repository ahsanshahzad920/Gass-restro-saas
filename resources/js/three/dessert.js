// Dessert hero: a glossy waffle cone with two scoops that bob and turn, sprinkles and berries in orbit.
// Scrolling through the hero morphs the scoop flavour (strawberry → pistachio → chocolate → mango);
// the page tint follows through a 'ws:flavour' event. Studio light, clearcoat materials.
import * as THREE from 'three';
import { animateWhileVisible, contactShadow, heroProgress, setup, tiltFromPointer, tryGlb, viewSize } from './common.js';

const FLAVOURS = [0xff8fb1, 0xa8d88f, 0x6b3a2a, 0xffb547].map((c) => new THREE.Color(c));
const TINTS = ['#ffd6e4', '#d8f3e0', '#ead8cf', '#ffe6b8'];

function waffleTexture() {
    const c = document.createElement('canvas');
    c.width = c.height = 128;
    const g = c.getContext('2d');
    g.fillStyle = '#d9a066';
    g.fillRect(0, 0, 128, 128);
    g.strokeStyle = '#b7834a';
    g.lineWidth = 6;
    for (let i = -128; i < 256; i += 22) {
        g.beginPath();
        g.moveTo(i, 0);
        g.lineTo(i + 128, 128);
        g.moveTo(i + 128, 0);
        g.lineTo(i, 128);
        g.stroke();
    }
    const t = new THREE.CanvasTexture(c);
    t.wrapS = t.wrapT = THREE.RepeatWrapping;
    t.repeat.set(3, 2);
    t.colorSpace = THREE.SRGBColorSpace;
    return t;
}

export async function mount(canvas, host) {
    const { renderer, scene } = setup(canvas, { exposure: 1 });
    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 50);
    camera.position.set(0, 0.4, 9);

    scene.add(new THREE.HemisphereLight(0xffffff, 0xffd6e4, 0.45));
    const key = new THREE.DirectionalLight(0xffffff, 2);
    key.position.set(3, 4, 5);
    scene.add(key);
    const rim = new THREE.DirectionalLight(0xc7b8ff, 1.4);
    rim.position.set(-4, 2, -3);
    scene.add(rim);

    // Everything moves together: beside the headline on wide screens, below it on phones.
    const world = new THREE.Group();
    scene.add(world);
    const cone = new THREE.Group();
    world.add(cone);
    const coneMesh = new THREE.Mesh(new THREE.ConeGeometry(0.95, 2.6, 96, 8, true), new THREE.MeshStandardMaterial({ map: waffleTexture(), roughness: 0.75, side: THREE.DoubleSide }));
    coneMesh.rotation.x = Math.PI;
    coneMesh.position.y = -1.1;
    cone.add(coneMesh);

    const scoopMat = new THREE.MeshPhysicalMaterial({ color: FLAVOURS[0].clone(), roughness: 0.35, clearcoat: 1, clearcoatRoughness: 0.15, sheen: 0.4 });
    const scoop1 = new THREE.Mesh(new THREE.SphereGeometry(1.0, 48, 32), scoopMat);
    scoop1.position.y = 0.45;
    scoop1.scale.y = 0.92;
    const scoop2 = new THREE.Mesh(new THREE.SphereGeometry(0.82, 48, 32), scoopMat);
    scoop2.position.y = 1.5;
    cone.add(scoop1, scoop2);
    const glb = await tryGlb('dessert', 4.6);
    if (glb) {
        [coneMesh, scoop1, scoop2].forEach((m) => (m.visible = false));
        glb.position.y -= 2.4;
        cone.add(glb);
    }
    const shadow = contactShadow(1.4, 0.35);
    shadow.position.y = -2.6;
    world.add(shadow);

    // Sprinkles (instanced) and a few berries in orbit.
    const sprinkleCount = 28;
    const sprinkles = new THREE.InstancedMesh(new THREE.CapsuleGeometry(0.035, 0.16, 4, 8), new THREE.MeshStandardMaterial({ roughness: 0.4 }), sprinkleCount);
    const colours = [0xff5c8a, 0x7c5cff, 0xffc21a, 0x2bb673, 0x4fb3ff];
    const orbit = Array.from({ length: sprinkleCount }, (_, i) => ({ r: 1.8 + Math.random() * 1.2, a: Math.random() * Math.PI * 2, y: -1.5 + Math.random() * 3.6, s: 0.2 + Math.random() * 0.3, spin: Math.random() * 3 }));
    orbit.forEach((_, i) => sprinkles.setColorAt(i, new THREE.Color(colours[i % colours.length])));
    world.add(sprinkles);
    const berries = Array.from({ length: 5 }, (_, i) => {
        const b = new THREE.Mesh(new THREE.SphereGeometry(0.14, 16, 12), new THREE.MeshPhysicalMaterial({ color: i % 2 ? 0x4b3fa8 : 0xd7263d, clearcoat: 1, roughness: 0.3 }));
        b.userData = { r: 2.2 + i * 0.25, a: (i / 5) * Math.PI * 2, y: -0.6 + i * 0.5 };
        world.add(b);
        return b;
    });

    const tilt = tiltFromPointer(host, 8);
    const dummy = new THREE.Object3D();
    let lastFlavour = -1;

    animateWhileVisible(host, renderer, camera, scene, (t, dt) => {
        // Fit the whole cone (and its orbit) inside the hero: beside the text when wide, under it when narrow.
        const view = viewSize(camera);
        const wide = host.clientWidth >= 1280;
        const scale = Math.min((view.h * (wide ? 0.8 : 0.42)) / 5.2, ((wide ? 0.3 : 0.92) * view.w) / 6.4);
        world.scale.setScalar(scale);
        world.position.set(wide ? view.w / 2 - 3.3 * scale - 0.3 : 0, wide ? 0 : -view.h / 2 + 2.9 * scale + 0.15, 0);
        cone.position.y = Math.sin(t * 1.4) * 0.06;
        cone.rotation.y += 0.35 * dt;
        cone.rotation.x = tilt.y;
        cone.rotation.z = -tilt.x * 0.5;

        // Flavour morph through four colours as the hero scrolls.
        const p = heroProgress(host) * (FLAVOURS.length - 1);
        const i = Math.min(FLAVOURS.length - 2, Math.floor(p));
        scoopMat.color.copy(FLAVOURS[i]).lerp(FLAVOURS[i + 1], p - i);
        const nearest = Math.round(p);
        if (nearest !== lastFlavour) {
            lastFlavour = nearest;
            window.dispatchEvent(new CustomEvent('ws:flavour', { detail: TINTS[nearest] }));
        }

        orbit.forEach((o, k) => {
            o.a += o.s * dt;
            dummy.position.set(Math.cos(o.a) * o.r, o.y + Math.sin(t + k) * 0.1, Math.sin(o.a) * o.r);
            dummy.rotation.set(o.spin + t, o.spin, t * 0.5);
            dummy.updateMatrix();
            sprinkles.setMatrixAt(k, dummy.matrix);
        });
        sprinkles.instanceMatrix.needsUpdate = true;
        berries.forEach((b) => {
            b.userData.a += 0.25 * dt;
            b.position.set(Math.cos(b.userData.a) * b.userData.r, b.userData.y, Math.sin(b.userData.a) * b.userData.r);
        });
    });
}
