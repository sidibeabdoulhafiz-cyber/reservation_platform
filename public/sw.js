/*
 * Service worker de CotaTrans (application installable).
 *
 * Mise en cache PRUDENTE : on ne garde jamais de vieux horaires.
 *  - Aucune page HTML n'est mise en cache. Les horaires, les places, les billets et les paiements viennent toujours
 *    du serveur. Sans réseau, la page « Pas de connexion » s'affiche à la place.
 *  - Jamais en cache : administration, Livewire, réservations, billets, contrôle, captures, profil, connexion, fichiers envoyés, POST.
 *  - En cache : images, logos et icônes du site, ainsi que la page hors connexion.
 * Changer VERSION à chaque modification de ce fichier : les anciens caches sont effacés.
 */
const VERSION = 'ct-v4';
const STATIQUE = VERSION + '-statique';
const HORS_LIGNE = '/hors-ligne.html';
const PRECHARGE = [HORS_LIGNE, '/images/logo-horizontal-blanc.svg', '/images/icone-192.png'];
const INTERDITS = ['/admin', '/livewire', '/reservations', '/mes-reservations', '/mes-billets', '/controle', '/captures', '/profile',
    '/login', '/logout', '/register', '/verification', '/forgot-password', '/reset-password', '/verify-email', '/confirm-password',
    '/storage', '/dev', '/notifications', '/alertes', '/push'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIQUE).then((c) => c.addAll(PRECHARGE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        for (const nom of await caches.keys()) {
            if (!nom.startsWith(VERSION)) await caches.delete(nom);
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;
    if (INTERDITS.some((p) => url.pathname === p || url.pathname.startsWith(p + '/'))) return;

    // Pages : toujours le réseau ; sans réseau, la page « Pas de connexion » (aucune page n'est servie depuis le cache).
    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(HORS_LIGNE)));
        return;
    }

    // Images, logos et icônes : cache puis mise à jour en arrière-plan.
    if (url.pathname.startsWith('/images/') || /^\/favicon|^\/apple-touch-icon/.test(url.pathname)) {
        event.respondWith(caches.open(STATIQUE).then(async (c) => {
            const enCache = await c.match(req);
            const reseau = fetch(req).then((rep) => { if (rep.ok) c.put(req, rep.clone()); return rep; }).catch(() => enCache);
            return enCache || reseau;
        }));
    }
    // Tout le reste (dont Livewire et les scripts de paiement) : comportement normal du navigateur.
});

// Notification Web Push (le contenu vient du serveur ; clic = ouvre la page indiquée sur ce site uniquement).
self.addEventListener('push', (event) => {
    let d = {};
    try { d = event.data ? event.data.json() : {}; } catch (e) { d = {}; }
    const options = {
        body: d.texte || '', icon: '/images/icone-192.png', badge: '/images/badge-notification.png', lang: 'fr', data: { url: d.url || '/alertes' },
    };
    // Suivi du car : même « tag » = la notification déjà affichée est mise à jour au lieu d'en ajouter une autre.
    if (d.tag) {
        options.tag = d.tag;
        options.renotify = d.sonne !== false;
        options.silent = d.sonne === false;
        options.timestamp = Date.now();
    }
    if (d.sonne !== false) options.vibrate = [200, 100, 200];
    if (d.fixe) {
        options.requireInteraction = true;
    }
    if (d.bouton) options.actions = [{ action: 'ouvrir', title: d.bouton }];
    // Grande image (affiche, car qui avance) : seulement une image de ce site.
    if (d.image) {
        try { const i = new URL(d.image, self.location.origin); if (i.origin === self.location.origin) options.image = i.href; } catch (e) {}
    }
    event.waitUntil(self.registration.showNotification(d.titre || 'CotaTrans', options));
});
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    let cible = '/alertes';
    try { const u = new URL(event.notification.data.url, self.location.origin); if (u.origin === self.location.origin) cible = u.href; } catch (e) {}
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((ouvertes) => {
        const deja = ouvertes.find((c) => c.url === cible);
        return deja ? deja.focus() : clients.openWindow(cible);
    }));
});
