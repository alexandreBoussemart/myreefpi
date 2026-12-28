/*
 * Modèle 3D du filtre à rouleau (page Filtre à rouleau) : public/build/models/filtre-rouleau.glb, filtre replié en V
 * généré depuis impression-3d/roller-filter-triangle/stl/Assembly_triangle.3mf (scripts/tools/3mf_to_glb.py, allégé,
 * un maillage par couleur). three.js 0.160.0 servi localement (build/js/vendor/three).
 */
import * as THREE from 'three';
import { GLTFLoader } from './vendor/three-0.188/GLTFLoader.js';
import { OrbitControls } from './vendor/three-0.188/OrbitControls.js';

/** couleurs des pièces (noms des maillages du GLB = couleurs d'impression) */
const COLORS = {
    corps: { color: 0x2a2c31, roughness: 0.5, metalness: 0.2 },       // pièces noires
    rouge: { color: 0xd7261e, roughness: 0.4, metalness: 0.05 },      // pièces rouges
    papier: { color: 0xf7f7f2, roughness: 0.85, metalness: 0 },       // papier propre
    papier_sale: { color: 0xc9b089, roughness: 0.9, metalness: 0 },   // papier usagé enroulé
    tuyaux: { color: 0xb0c4de, roughness: 0.6, metalness: 0.1, transparent: true, opacity: 0.55 }, // tuyaux d'arrivée
};

const box = document.getElementById('roller-3d');

/** Navigateur sans WebGL ou modèle introuvable : image fixe du filtre. */
function fallback(status) {
    const img = new Image();
    img.src = box.dataset.fallback;
    img.alt = 'Filtre à rouleau (vue fixe)';
    img.className = 'roller-3d-fallback';
    img.onerror = () => { status.textContent = 'Affichage 3D indisponible sur ce navigateur.'; };
    status.replaceWith(img);
}

if (box) {
    const status = box.querySelector('.roller-3d-status');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    } catch (e) {
        fallback(status);
    }
    if (renderer) {
        renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
        box.appendChild(renderer.domElement);

        const scene = new THREE.Scene();
        const camera = new THREE.PerspectiveCamera(35, 1, 1, 5000);
        scene.add(new THREE.HemisphereLight(0xffffff, 0x9fc9d9, 1.6));
        const sun = new THREE.DirectionalLight(0xffffff, 1.8);
        sun.position.set(300, 500, 400);
        scene.add(sun);
        const fill = new THREE.DirectionalLight(0xcaf0f8, 0.8);
        fill.position.set(-400, 100, -300);
        scene.add(fill);

        const controls = new OrbitControls(camera, renderer.domElement);
        controls.enableDamping = true;
        controls.autoRotate = !reduced;
        controls.autoRotateSpeed = 1.2;
        controls.enablePan = false;
        renderer.domElement.addEventListener('pointerdown', () => { controls.autoRotate = false; });

        const resize = () => {
            const w = box.clientWidth, h = box.clientHeight;
            renderer.setSize(w, h, false);
            camera.aspect = w / h;
            camera.updateProjectionMatrix();
        };
        new ResizeObserver(resize).observe(box);
        resize();

        new GLTFLoader().load(box.dataset.model, (gltf) => {
            const model = gltf.scene;
            model.traverse((o) => {
                if (o.isMesh) {
                    if (!o.geometry.attributes.normal) {
                        o.geometry.computeVertexNormals(); // le GLB allégé n'embarque pas les normales
                    }
                    const look = COLORS[o.name] || COLORS[o.parent && o.parent.name];
                    o.material = new THREE.MeshStandardMaterial(look || { color: 0x888888 });
                    o.material.side = THREE.DoubleSide;
                }
            });
            scene.add(model);
            const size = new THREE.Box3().setFromObject(model).getSize(new THREE.Vector3()).length();
            camera.position.set(size * 0.75, size * 0.55, size * 0.95);
            controls.minDistance = size * 0.5;
            controls.maxDistance = size * 3;
            controls.target.set(0, 0, 0);
            controls.update();
            status.remove();
        }, undefined, () => {
            renderer.setAnimationLoop(null);
            renderer.domElement.remove();
            fallback(status);
        });

        renderer.setAnimationLoop(() => {
            controls.update();
            renderer.render(scene, camera);
        });
    }
}
