// Spice & Heritage hero: a smooth hammered-copper handi with rim, lid and handles on a dark stone
// plate, lit by a studio environment plus warm key and saffron rim lights. Spice particles drift up,
// steam rises. Slow auto-rotate (0.15 rad/s), pointer tilt up to 8°. /3d/heritage.glb replaces the pot.
import * as THREE from 'three';
import { animateWhileVisible, contactShadow, setup, steamTexture, tiltFromPointer, tryGlb } from './common.js';

function handi() {
    const copper = new THREE.MeshPhysicalMaterial({ color: 0xb87333, metalness: 0.9, roughness: 0.35, clearcoat: 0.3, clearcoatRoughness: 0.4, envMapIntensity: 1.1 });
    const group = new THREE.Group();

    // Smooth profile: a spline through the belly, neck and flared lip.
    const curve = new THREE.SplineCurve([
        new THREE.Vector2(0.001, 0), new THREE.Vector2(0.85, 0.03), new THREE.Vector2(1.32, 0.32), new THREE.Vector2(1.5, 0.78),
        new THREE.Vector2(1.42, 1.18), new THREE.Vector2(1.12, 1.48), new THREE.Vector2(0.98, 1.6), new THREE.Vector2(1.04, 1.7), new THREE.Vector2(1.12, 1.76),
    ]);
    const pot = new THREE.Mesh(new THREE.LatheGeometry(curve.getPoints(60), 96), copper);
    pot.geometry.computeVertexNormals();
    group.add(pot);

    // Rolled rim.
    const rim = new THREE.Mesh(new THREE.TorusGeometry(1.1, 0.05, 24, 128), copper);
    rim.rotation.x = Math.PI / 2;
    rim.position.y = 1.77;
    group.add(rim);

    // Lid: a shallow dome resting slightly open, with a small knob.
    const lidCurve = new THREE.SplineCurve([new THREE.Vector2(0.001, 0.32), new THREE.Vector2(0.45, 0.28), new THREE.Vector2(0.85, 0.14), new THREE.Vector2(1.08, 0)]);
    const lid = new THREE.Mesh(new THREE.LatheGeometry(lidCurve.getPoints(30), 96), copper);
    lid.geometry.computeVertexNormals();
    lid.position.set(0.18, 1.78, 0);
    lid.rotation.z = -0.12;
    const knob = new THREE.Mesh(new THREE.SphereGeometry(0.12, 32, 16), copper);
    knob.position.y = 0.36;
    lid.add(knob);
    group.add(lid);

    // Two looped handles.
    [-1, 1].forEach((side) => {
        const handle = new THREE.Mesh(new THREE.TorusGeometry(0.2, 0.045, 20, 48, Math.PI * 1.2), copper);
        handle.position.set(side * 1.46, 1.22, 0);
        handle.rotation.set(Math.PI / 2, 0, side > 0 ? -Math.PI / 2 - 0.3 : Math.PI / 2 + 0.3);
        group.add(handle);
    });

    return group;
}

/** Warm dark stone: mottled colour with fine speckles, and a matching roughness variation. */
function stoneMaps() {
    const size = 256;
    const colour = document.createElement('canvas');
    const rough = document.createElement('canvas');
    colour.width = colour.height = rough.width = rough.height = size;
    const c = colour.getContext('2d');
    const r = rough.getContext('2d');
    c.fillStyle = '#3a2c24';
    c.fillRect(0, 0, size, size);
    r.fillStyle = '#c8c8c8';
    r.fillRect(0, 0, size, size);
    for (let i = 0; i < 160; i++) {
        // Soft mottling blotches.
        const x = Math.random() * size;
        const y = Math.random() * size;
        const rad = 8 + Math.random() * 30;
        const g = c.createRadialGradient(x, y, 0, x, y, rad);
        const warm = Math.random() > 0.5;
        g.addColorStop(0, warm ? 'rgba(92,64,46,0.35)' : 'rgba(26,19,15,0.35)');
        g.addColorStop(1, 'rgba(0,0,0,0)');
        c.fillStyle = g;
        c.fillRect(x - rad, y - rad, rad * 2, rad * 2);
        const gr = r.createRadialGradient(x, y, 0, x, y, rad);
        gr.addColorStop(0, warm ? 'rgba(150,150,150,0.5)' : 'rgba(240,240,240,0.5)');
        gr.addColorStop(1, 'rgba(0,0,0,0)');
        r.fillStyle = gr;
        r.fillRect(x - rad, y - rad, rad * 2, rad * 2);
    }
    for (let i = 0; i < 2200; i++) {
        // Fine speckles (quartz and dark grains).
        const v = Math.random();
        c.fillStyle = v > 0.7 ? 'rgba(190,160,130,0.35)' : 'rgba(15,10,8,0.45)';
        c.fillRect(Math.random() * size, Math.random() * size, 1, 1);
    }
    const color = new THREE.CanvasTexture(colour);
    color.colorSpace = THREE.SRGBColorSpace;
    const roughTex = new THREE.CanvasTexture(rough);
    [color, roughTex].forEach((t) => {
        t.wrapS = t.wrapT = THREE.RepeatWrapping;
        t.repeat.set(2, 2);
    });
    return { color, rough: roughTex };
}

export async function mount(canvas, host) {
    const { renderer, scene } = setup(canvas, { exposure: 1.05 });
    const camera = new THREE.PerspectiveCamera(32, 1, 0.1, 50);
    camera.position.set(0, 2.2, 7.6);
    camera.lookAt(0, 0.75, 0);

    const key = new THREE.DirectionalLight(0xffd29a, 1.8);
    key.position.set(3, 5, 4);
    const rim = new THREE.DirectionalLight(0xff8a3d, 2.2);
    rim.position.set(-3, 2.5, -4);
    scene.add(key, rim, new THREE.HemisphereLight(0xffe7c4, 0x2a1a12, 0.25));

    const group = new THREE.Group();
    scene.add(group);

    const stone = stoneMaps();
    const plate = new THREE.Mesh(new THREE.CylinderGeometry(2.15, 2.25, 0.2, 96), new THREE.MeshPhysicalMaterial({ map: stone.color, roughnessMap: stone.rough, roughness: 1, metalness: 0.02, clearcoat: 0.08, envMapIntensity: 0.6 }));
    plate.position.y = -0.1;
    group.add(plate);
    const shadow = contactShadow(1.9, 0.55);
    shadow.position.y = 0.005;
    group.add(shadow);
    group.add((await tryGlb('heritage', 3.2)) ?? handi());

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
        new THREE.PointsMaterial({ size: 0.06, vertexColors: true, transparent: true, opacity: 0.9, depthWrite: false }),
    );
    scene.add(particles);

    const steamMat = new THREE.SpriteMaterial({ map: steamTexture(), transparent: true, depthWrite: false, opacity: 0 });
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
        for (let i = 0; i < count; i++) {
            positions[i * 3 + 1] += speeds[i] * dt;
            positions[i * 3] += Math.sin(t + i) * 0.002;
            if (positions[i * 3 + 1] > 3.6) reset(i, false);
        }
        particles.geometry.attributes.position.needsUpdate = true;
        steam.forEach((s) => {
            const p = (t * 0.18 + s.userData.phase) % 1;
            s.position.set(Math.sin(p * 6 + s.userData.phase * 9) * 0.25, 2.1 + p * 1.8, 0);
            s.scale.setScalar(0.6 + p * 1.4);
            s.material.opacity = Math.sin(p * Math.PI) * 0.3;
        });
    });
}
