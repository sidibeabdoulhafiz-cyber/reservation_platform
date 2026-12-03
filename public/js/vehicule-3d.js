/*
 * Image 3D FIXE d'un véhicule (comme dans Yango) : rendue une seule fois en image, à la couleur du véhicule.
 * Aucune interaction : le défilement de la page n'est jamais bloqué. Three.js est hébergé sur le site.
 * Si l'administrateur a fourni un vrai modèle (.glb), c'est lui qui est photographié.
 */
import * as THREE from 'three';
import { RoundedBoxGeometry } from '/vendor/geometries/RoundedBoxGeometry.js';

const DIMS = {
    standard: { L: 11, W: 2.5, H: 3.2, roue: 0.55, rangs: 9, essieux: [-3.6, 3.4] },
    minicar:  { L: 7.4, W: 2.2, H: 2.7, roue: 0.45, rangs: 5, essieux: [-2.4, 2.3] },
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


let rendu = null;
function moteur() {
    if (rendu) return rendu;
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
    renderer.setPixelRatio(2);
    renderer.setSize(480, 300, false);
    renderer.shadowMap.enabled = true;
    rendu = { renderer };
    return rendu;
}

async function photographier(couleur, modele) {
    const cle = 'ct-veh:' + couleur + ':' + (modele || '');
    try { const c = sessionStorage.getItem(cle); if (c) return c; } catch (e) {}

    const { renderer } = moteur();
    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(32, 480 / 300, 0.1, 500);
    scene.add(new THREE.HemisphereLight(0xffffff, 0x9aa7b5, 1.8));
    const soleil = new THREE.DirectionalLight(0xffffff, 2.4);
    soleil.position.set(6, 12, 9);
    soleil.castShadow = true;
    scene.add(soleil);
    const sol = new THREE.Mesh(new THREE.CircleGeometry(14, 48), new THREE.ShadowMaterial({ opacity: 0.16 }));
    sol.rotation.x = -Math.PI / 2;
    sol.receiveShadow = true;
    scene.add(sol);

    let objet = null;
    if (modele) {
        try {
            const { GLTFLoader } = await import('/vendor/three/GLTFLoader.js');
            objet = (await new GLTFLoader().loadAsync(modele)).scene;
            objet.traverse((o) => { if (o.isMesh) o.castShadow = true; });
        } catch (e) { objet = null; }
    }
    if (!objet) objet = dessiner('minicar', couleur);
    scene.add(objet);

    // Vue de trois quarts avant, légèrement en hauteur (style application de VTC)
    const box = new THREE.Box3().setFromObject(objet);
    const t = box.getSize(new THREE.Vector3()).length();
    const c = box.getCenter(new THREE.Vector3());
    camera.position.set(c.x + t * 0.95, c.y + t * 0.42, c.z + t * 1.05);
    camera.lookAt(c);
    renderer.render(scene, camera);
    const url = renderer.domElement.toDataURL('image/png');
    scene.traverse((o) => { if (o.geometry) o.geometry.dispose(); });
    try { sessionStorage.setItem(cle, url); } catch (e) {}
    return url;
}

async function init() {
    const imgs = [...document.querySelectorAll('img[data-vehicule-img]:not([data-pret])')];
    for (const img of imgs) {
        img.dataset.pret = '1';
        try { img.src = await photographier(img.dataset.couleur || '#FB7212', img.dataset.modele || ''); }
        catch (e) { img.src = '/images/logo-icone.svg'; }
    }
}
init();
document.addEventListener('livewire:navigated', init);
document.addEventListener('livewire:init', () => window.Livewire?.hook?.('commit', ({ succeed }) => succeed(() => queueMicrotask(init))));
