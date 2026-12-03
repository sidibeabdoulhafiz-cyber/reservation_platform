/*
 * Vue 3D d'un véhicule (Three.js hébergé sur le site, aucun service externe).
 * - Si l'administrateur a fourni un modèle réel (.glb), il est affiché.
 * - Sinon, un modèle est dessiné selon la catégorie (car standard, mini-car, VIP) et la couleur du véhicule.
 * Rotation au doigt / à la souris, zoom au pincement. Le rendu ne démarre que quand la vue est visible.
 */
import * as THREE from 'three';
import { OrbitControls } from '/vendor/three/OrbitControls.js';
import { RoundedBoxGeometry } from '/vendor/geometries/RoundedBoxGeometry.js';

const DIMS = {
    standard: { L: 11, W: 2.5, H: 3.2, roue: 0.55, rangs: 9, essieux: [-3.6, 3.4] },
    minicar:  { L: 7,  W: 2.2, H: 2.8, roue: 0.45, rangs: 5, essieux: [-2.2, 2.1] },
    vip:      { L: 5.4, W: 2.0, H: 2.1, roue: 0.42, rangs: 3, essieux: [-1.7, 1.8] },
};

function boite(l, h, w, mat, x, y, z, rayon = 0) {
    const geo = rayon > 0 ? new RoundedBoxGeometry(l, h, w, 4, Math.min(rayon, l / 2, h / 2, w / 2) * 0.999) : new THREE.BoxGeometry(l, h, w);
    const m = new THREE.Mesh(geo, mat);
    m.position.set(x, y, z);
    m.castShadow = true;
    return m;
}

function dessiner(categorie, couleur) {
    const d = DIMS[categorie] || DIMS.standard;
    const g = new THREE.Group();
    const peinture = new THREE.MeshStandardMaterial({ color: couleur, metalness: categorie === 'vip' ? 0.7 : 0.35, roughness: categorie === 'vip' ? 0.25 : 0.45 });
    const vitre = new THREE.MeshStandardMaterial({ color: categorie === 'vip' ? 0x0b0f16 : 0x1d2a3a, metalness: 0.9, roughness: 0.1, transparent: true, opacity: 0.92 });
    const noir = new THREE.MeshStandardMaterial({ color: 0x15161a, roughness: 0.8 });
    const chrome = new THREE.MeshStandardMaterial({ color: 0xd9dde3, metalness: 1, roughness: 0.2 });
    const phare = new THREE.MeshStandardMaterial({ color: 0xfff6d5, emissive: 0xfff1b0, emissiveIntensity: 0.6 });
    const feu = new THREE.MeshStandardMaterial({ color: 0xc0151b, emissive: 0x8a0d10, emissiveIntensity: 0.5 });

    const bas = d.roue * 0.9;
    // Carrosserie : bas plus large, haut légèrement plus étroit (look arrondi)
    g.add(boite(d.L, d.H * 0.55, d.W, peinture, 0, bas + d.H * 0.275, 0, 0.28));
    g.add(boite(d.L * (categorie === 'vip' ? 0.62 : 0.97), d.H * 0.47, d.W * 0.94, peinture, categorie === 'vip' ? -d.L * 0.06 : 0, bas + d.H * 0.76, 0, categorie === 'vip' ? 0.35 : 0.3));

    // Vitres latérales
    const nb = d.rangs;
    const zoneVitree = categorie === 'vip' ? d.L * 0.56 : d.L * 0.82;
    const largeurVitre = zoneVitree / nb * 0.86;
    for (let i = 0; i < nb; i++) {
        const x = -zoneVitree / 2 + (i + 0.5) * (zoneVitree / nb) + (categorie === 'vip' ? -d.L * 0.06 : -d.L * 0.04);
        for (const cote of [-1, 1]) {
            g.add(boite(largeurVitre, d.H * 0.32, 0.04, vitre, x, bas + d.H * 0.78, cote * (d.W * 0.48 + 0.01)));
        }
    }
    // Pare-brise et lunette arrière
    const avantX = categorie === 'vip' ? d.L * 0.25 : d.L / 2;
    g.add(boite(0.05, d.H * 0.36, d.W * 0.86, vitre, avantX - (categorie === 'vip' ? 0 : 0.01), bas + d.H * 0.78, 0));
    g.add(boite(0.05, d.H * 0.3, d.W * 0.8, vitre, -(categorie === 'vip' ? d.L * 0.37 : d.L / 2) + 0.01, bas + d.H * 0.8, 0));

    // Phares, feux, calandre
    for (const cote of [-1, 1]) {
        g.add(boite(0.06, 0.16, 0.38, phare, d.L / 2 + 0.01, bas + d.H * 0.32, cote * d.W * 0.34));
        g.add(boite(0.06, 0.22, 0.22, feu, -d.L / 2 - 0.01, bas + d.H * 0.34, cote * d.W * 0.38));
    }
    g.add(boite(0.05, 0.22, d.W * 0.4, chrome, d.L / 2 + 0.02, bas + d.H * 0.18, 0));
    g.add(boite(d.L * 1.01, 0.12, d.W * 1.02, noir, 0, bas + 0.06, 0));   // bas de caisse / pare-chocs
    if (categorie === 'vip') {
        g.add(boite(d.L * 0.98, 0.05, 0.02, chrome, 0, bas + d.H * 0.5, d.W / 2 + 0.01));
        g.add(boite(d.L * 0.98, 0.05, 0.02, chrome, 0, bas + d.H * 0.5, -d.W / 2 - 0.01));
    } else {
        // Bande décorative et porte passagers
        g.add(boite(d.L * 0.99, 0.18, 0.02, new THREE.MeshStandardMaterial({ color: 0xffffff }), 0, bas + d.H * 0.46, d.W / 2 + 0.01));
        g.add(boite(0.9, d.H * 0.62, 0.03, vitre, d.L / 2 - 1.1, bas + d.H * 0.4, d.W / 2 + 0.02));
    }

    // Roues
    const pneu = new THREE.CylinderGeometry(d.roue, d.roue, 0.32, 28);
    const jante = new THREE.CylinderGeometry(d.roue * 0.55, d.roue * 0.55, 0.34, 20);
    for (const x of d.essieux) {
        for (const cote of [-1, 1]) {
            const r = new THREE.Mesh(pneu, noir);
            r.rotation.x = Math.PI / 2;
            r.position.set(x, d.roue, cote * (d.W / 2 - 0.12));
            r.castShadow = true;
            g.add(r);
            const j = new THREE.Mesh(jante, chrome);
            j.rotation.x = Math.PI / 2;
            j.position.copy(r.position);
            g.add(j);
        }
    }
    // Rétroviseurs
    for (const cote of [-1, 1]) {
        g.add(boite(0.08, 0.3, 0.12, noir, avantX - 0.2, bas + d.H * 0.72, cote * (d.W / 2 + 0.12)));
    }
    return g;
}

function cadrer(camera, controls, objet) {
    const box = new THREE.Box3().setFromObject(objet);
    const taille = box.getSize(new THREE.Vector3()).length();
    const centre = box.getCenter(new THREE.Vector3());
    controls.target.copy(centre);
    camera.position.set(centre.x + taille * 0.75, centre.y + taille * 0.38, centre.z + taille * 0.95);
    camera.near = taille / 100;
    camera.far = taille * 20;
    camera.updateProjectionMatrix();
    controls.update();
}

async function monter(el) {
    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(40, 1, 0.1, 500);
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.shadowMap.enabled = true;
    el.querySelector('.v3d-scene').appendChild(renderer.domElement);

    scene.add(new THREE.HemisphereLight(0xffffff, 0x8899aa, 1.6));
    const soleil = new THREE.DirectionalLight(0xffffff, 2.2);
    soleil.position.set(8, 14, 10);
    soleil.castShadow = true;
    scene.add(soleil);
    const sol = new THREE.Mesh(new THREE.CircleGeometry(14, 48), new THREE.ShadowMaterial({ opacity: 0.18 }));
    sol.rotation.x = -Math.PI / 2;
    sol.receiveShadow = true;
    scene.add(sol);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.autoRotate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    controls.autoRotateSpeed = 1.2;
    controls.enablePan = false;
    controls.maxPolarAngle = Math.PI * 0.49;
    controls.addEventListener('start', () => { controls.autoRotate = false; });

    let objet = null;
    const url = el.dataset.modele;
    if (url) {
        try {
            const { GLTFLoader } = await import('/vendor/three/GLTFLoader.js');
            const gltf = await new GLTFLoader().loadAsync(url);
            objet = gltf.scene;
            objet.traverse((o) => { if (o.isMesh) o.castShadow = true; });
        } catch (e) {
            objet = null;   // modèle illisible : on retombe sur le modèle dessiné
        }
    }
    if (!objet) objet = dessiner(el.dataset.categorie, el.dataset.couleur || '#FB7212');
    scene.add(objet);
    cadrer(camera, controls, objet);

    const taille = () => {
        const w = el.clientWidth, h = Math.max(220, Math.round(w * 0.62));
        renderer.setSize(w, h, false);
        renderer.domElement.style.width = '100%';
        renderer.domElement.style.height = h + 'px';
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
    };
    taille();
    new ResizeObserver(taille).observe(el);

    let visible = true;
    new IntersectionObserver((e) => { visible = e[0].isIntersecting; }).observe(el);
    renderer.setAnimationLoop(() => {
        if (!visible) return;
        controls.update();
        renderer.render(scene, camera);
    });
    el.classList.add('pret');
}

function init() {
    document.querySelectorAll('[data-vehicule-3d]:not([data-monte])').forEach((el) => {
        el.dataset.monte = '1';
        const lancer = () => monter(el).catch(() => el.classList.add('erreur'));
        // Ne charge la 3D que si on l'ouvre (économie de données mobiles)
        const bouton = el.querySelector('.v3d-lancer');
        if (bouton) bouton.addEventListener('click', () => { bouton.remove(); lancer(); }, { once: true });
        else lancer();
    });
}
init();
document.addEventListener('livewire:navigated', init);
document.addEventListener('livewire:init', () => window.Livewire?.hook?.('commit', ({ succeed }) => succeed(() => queueMicrotask(init))));
