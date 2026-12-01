// Fast-food hero: a rounded burger — domed top bun with sesame seeds on its surface, bumpy patties,
// cheese slices whose corners droop, a wavy lettuce leaf, two tomato slices and a rounded bottom bun.
// It starts "exploded"; scrolling the hero drops the layers into a stack with a small bounce.
// Red and yellow rim lights on a dark stage. /3d/fastfood.glb replaces the procedural burger.
import * as THREE from 'three';
import { animateWhileVisible, contactShadow, heroProgress, setup, tiltFromPointer, tryGlb } from './common.js';

const phys = (color, roughness, extra = {}) => new THREE.MeshPhysicalMaterial({ color, roughness, ...extra });

/** Rounded-edge disc (a lathe of a rounded rectangle), optionally bumpy. */
function roundedDisc(radius, height, round, bump = 0) {
    const pts = [];
    const steps = 10;
    pts.push(new THREE.Vector2(0.001, 0));
    for (let i = 0; i <= steps; i++) {
        const a = -Math.PI / 2 + (i / steps) * Math.PI;
        pts.push(new THREE.Vector2(radius - round + Math.cos(a) * round, height / 2 + Math.sin(a) * (height / 2)));
    }
    pts.push(new THREE.Vector2(0.001, height));
    const geo = new THREE.LatheGeometry(pts, 96);
    if (bump > 0) {
        const p = geo.attributes.position;
        const v = new THREE.Vector3();
        for (let i = 0; i < p.count; i++) {
            v.fromBufferAttribute(p, i);
            const n = Math.sin(v.x * 7.1) * Math.cos(v.z * 6.3) + Math.sin((v.x + v.z) * 11.7) * 0.5;
            const scale = 1 + n * bump * 0.03;
            p.setXYZ(i, v.x * scale, v.y + n * bump * 0.02, v.z * scale);
        }
    }
    geo.computeVertexNormals();
    return geo;
}

function cheeseSlice() {
    const geo = new THREE.PlaneGeometry(3.4, 3.4, 32, 32);
    geo.rotateX(-Math.PI / 2);
    const p = geo.attributes.position;
    for (let i = 0; i < p.count; i++) {
        const x = p.getX(i);
        const z = p.getZ(i);
        const d = Math.max(Math.abs(x), Math.abs(z));
        const corner = Math.hypot(x, z);
        p.setY(i, -(Math.max(0, corner - 1.7) ** 2) * 0.55 - Math.max(0, d - 1.6) * 0.08);
    }
    geo.computeVertexNormals();
    const mesh = new THREE.Mesh(geo, phys(0xffb81c, 0.35, { side: THREE.DoubleSide, clearcoat: 0.4 }));
    mesh.rotation.y = Math.PI / 4;
    return mesh;
}

function lettuce() {
    const geo = new THREE.RingGeometry(0.2, 2.15, 128, 6);
    geo.rotateX(-Math.PI / 2);
    const p = geo.attributes.position;
    for (let i = 0; i < p.count; i++) {
        const x = p.getX(i);
        const z = p.getZ(i);
        const r = Math.hypot(x, z);
        const a = Math.atan2(z, x);
        p.setY(i, Math.sin(a * 14) * 0.09 * (r / 2.15) ** 2 + Math.sin(a * 5) * 0.03);
    }
    geo.computeVertexNormals();
    return new THREE.Mesh(geo, phys(0x58b947, 0.55, { side: THREE.DoubleSide, sheen: 0.5, sheenColor: new THREE.Color(0xc8f0a0) }));
}

function burger() {
    const layers = [];
    const group = new THREE.Group();
    const add = (mesh, y) => {
        mesh.userData.restY = y;
        group.add(mesh);
        layers.push(mesh);
        return mesh;
    };
    const bun = phys(0xd08a3c, 0.55, { clearcoat: 0.25, clearcoatRoughness: 0.5 });
    const meat = phys(0x4a2615, 0.8);

    add(new THREE.Mesh(roundedDisc(1.75, 0.5, 0.22), bun), 0);
    add(new THREE.Mesh(roundedDisc(1.85, 0.42, 0.18, 1), meat), 0.48);
    add(cheeseSlice(), 0.93);
    add(lettuce(), 1.0);
    const tomato = new THREE.Group();
    [[-0.55, 0.1], [0.6, -0.15]].forEach(([x, z]) => {
        const slice = new THREE.Mesh(roundedDisc(0.95, 0.12, 0.05), phys(0xd7263d, 0.4, { clearcoat: 0.6 }));
        slice.position.set(x, 0, z);
        tomato.add(slice);
    });
    add(tomato, 1.12);
    add(new THREE.Mesh(roundedDisc(1.85, 0.42, 0.18, 1), meat), 1.26);
    add(cheeseSlice(), 1.7);

    // Domed top bun with sesame seeds sitting on its surface.
    const top = new THREE.Group();
    const domeGeo = new THREE.SphereGeometry(1.85, 96, 48, 0, Math.PI * 2, 0, Math.PI / 2);
    const dome = new THREE.Mesh(domeGeo, bun);
    dome.scale.y = 0.62;
    top.add(dome);
    const seedGeo = new THREE.SphereGeometry(1, 12, 8);
    const seeds = new THREE.InstancedMesh(seedGeo, phys(0xfff3d6, 0.5), 40);
    const d = new THREE.Object3D();
    for (let i = 0; i < 40; i++) {
        // Even spread over the dome (golden angle), kept off the very edge.
        const y = 1 - (i / 40) * 0.75;
        const r = Math.sqrt(1 - y * y);
        const a = i * 2.399;
        const n = new THREE.Vector3(Math.cos(a) * r, y, Math.sin(a) * r);
        d.position.set(n.x * 1.85, n.y * 1.85 * 0.62 + 0.01, n.z * 1.85);
        d.lookAt(d.position.clone().add(new THREE.Vector3(n.x, n.y / 0.62, n.z)));
        d.rotateZ(a);
        d.scale.set(0.07, 0.035, 0.035);
        d.updateMatrix();
        seeds.setMatrixAt(i, d.matrix);
    }
    top.add(seeds);
    add(top, 1.78);

    return { group, layers };
}

export async function mount(canvas, host) {
    const { renderer, scene } = setup(canvas, { exposure: 1 });
    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 60);
    camera.position.set(0, 1.8, 12.5);
    camera.lookAt(0, 0.6, 0);

    const key = new THREE.DirectionalLight(0xffffff, 1.2);
    key.position.set(2, 5, 6);
    const red = new THREE.DirectionalLight(0xff3b1f, 3);
    red.position.set(-5, 2, -3);
    const yellow = new THREE.DirectionalLight(0xffc21a, 2.4);
    yellow.position.set(5, 1, -3);
    scene.add(key, red, yellow);

    const stage = new THREE.Group();
    stage.position.y = -1.75;
    scene.add(stage);
    const shadow = contactShadow(2.4, 0.6);
    shadow.position.y = -0.01;
    stage.add(shadow);

    const glb = await tryGlb('fastfood', 3.6);
    const { group, layers } = glb ? { group: glb, layers: [] } : burger();
    stage.add(group);

    const tilt = tiltFromPointer(host, 8);
    const land = (x) => (x >= 1 ? 1 : 1 + 2.2 * (x - 1) ** 3 + 1.2 * (x - 1) ** 2);

    animateWhileVisible(host, renderer, camera, scene, (t, dt) => {
        const p = land(Math.min(1, heroProgress(host) * 1.6));
        layers.forEach((layer, i) => (layer.position.y = layer.userData.restY + (1 - p) * i * 0.34));
        group.rotation.y += 0.3 * dt;
        stage.rotation.x = 0.12 + tilt.y;
        stage.rotation.z = -tilt.x * 0.5;
    });
}
