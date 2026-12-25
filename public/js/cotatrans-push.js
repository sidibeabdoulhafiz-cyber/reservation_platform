/* Notifications sur l'appareil (clé publique VAPID seulement ; la clé privée reste sur le serveur). */
(function () {
    'use strict';
    if (window.ctPushPret) return;   // jamais deux fois sur la même page
    window.ctPushPret = true;
    var ua = navigator.userAgent || '';
    var iphone = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var possible = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    function cle(s) {
        var p = '='.repeat((4 - (s.length % 4)) % 4), r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(r, function (c) { return c.charCodeAt(0); });
    }
    function dire(carte, texte, bouton) {
        carte.hidden = false;
        carte.querySelector('[data-push-texte]').textContent = texte;
        carte.querySelector('[data-push-bouton]').hidden = !bouton;
    }
    // Un téléphone prêté ou partagé : l'abonnement suit le compte connecté.
    function marque(el) { return el.dataset.cle + ':' + (el.dataset.compte || ''); }
    function noter(el) { try { sessionStorage.setItem('ct-push', marque(el)); } catch (e) {} }
    /** Téléphone déjà d'accord : abonnement vérifié une fois par visite, sans rien demander. */
    function verifier(el) {
        try { if (sessionStorage.getItem('ct-push') === marque(el)) return Promise.resolve(); } catch (e) {}
        return abonner(el.dataset.cle).then(function () { noter(el); });
    }
    async function abonner(clePublique) {
        var reg = await navigator.serviceWorker.ready;
        var opt = { userVisibleOnly: true, applicationServerKey: cle(clePublique) };
        var sub;
        try { sub = await reg.pushManager.subscribe(opt); } catch (e) {
            // Ancien abonnement fait avec une autre clé : on le remplace.
            var ancien = await reg.pushManager.getSubscription();
            if (!ancien) throw e;
            await ancien.unsubscribe();
            sub = await reg.pushManager.subscribe(opt);
        }
        var rep = await fetch('/push/abonner', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify(sub.toJSON()),
        });
        if (!rep.ok) throw new Error('abonnement refusé');
    }

    function preparer() {
        document.querySelectorAll('[data-push]').forEach(function (carte) {
            if (carte.dataset.pret) return;
            carte.dataset.pret = '1';
            if (!possible) {
                if (iphone && window.navigator.standalone) dire(carte, 'Pour les notifications, mettez votre iPhone à jour : iOS 16.4 au minimum (Réglages, Général, Mise à jour logicielle).', false);
                else if (iphone) dire(carte, 'Sur iPhone : touchez Partager, puis « Sur l’écran d’accueil ». Ouvrez ensuite CotaTrans depuis cette icône pour activer les notifications.', false);
                return;
            }
            if (Notification.permission === 'denied') { dire(carte, 'Les notifications sont bloquées. Autorisez-les pour ce site dans les réglages de votre navigateur.', false); return; }
            if (Notification.permission === 'granted') {
                // Avec la fenêtre du site, c'est elle qui vérifie l'abonnement (une seule demande au serveur).
                if (!document.querySelector('[data-push-invite]')) verifier(carte).catch(function () { carte.hidden = false; });
                return;
            }
            carte.hidden = false;
        });
    }

    document.addEventListener('click', async function (e) {
        var b = e.target.closest('[data-push-bouton]');
        if (!b) return;
        var carte = b.closest('[data-push]');
        b.disabled = true;
        try {
            if ((await Notification.requestPermission()) !== 'granted') { dire(carte, 'Notifications non autorisées. Vous pouvez les autoriser dans les réglages de votre navigateur.', false); return; }
            await abonner(carte.dataset.cle);
            noter(carte);
            dire(carte, 'C’est activé sur cet appareil. Vous serez prévenu à chaque étape.', false);
        } catch (err) { dire(carte, 'L’activation n’a pas marché. Vérifiez votre connexion et réessayez.', true); }
        b.disabled = false;
    });

    /* ---- Activation sur tout le site ---- */
    var JOUR = 86400000;
    // Chrome, Edge, Samsung : la question du téléphone peut s'afficher à l'ouverture. Safari et Firefox attendent un toucher.
    var chromium = !!window.chrome || 'userAgentData' in navigator;
    function plusTard(jours) { try { localStorage.setItem('ct-push-attendre', String(Date.now() + jours * JOUR)); } catch (e) {} }
    function patiente() { try { return Date.now() < Number(localStorage.getItem('ct-push-attendre') || 0); } catch (e) { return false; } }
    function visible(el) { return !!el && getComputedStyle(el).display !== 'none'; }
    // Un seul message à la fois : les cookies ou une fenêtre ouverte d'abord.
    function occupe() { return visible(document.querySelector('.cookie')) || !!document.querySelector('dialog[open]'); }
    function quandLibre(f, suite) {
        if (!document.body.contains(f) || patiente()) return;
        if (occupe()) setTimeout(function () { quandLibre(f, suite); }, 1500); else suite();
    }

    /** Aucune question de CotaTrans : seulement celle du téléphone, que le navigateur impose à tous les sites. */
    async function demander(f) {
        if (Notification.permission !== 'default' || patiente()) return;
        plusTard(1);   // page quittée pendant la question : pas de nouvel essai avant demain (Chrome bloque les sites trop insistants)
        try {
            var reponse = await Notification.requestPermission();
            if (reponse === 'default') plusTard(3);
            if (reponse !== 'granted') return;
            await verifier(f);
            document.querySelectorAll('[data-push]').forEach(function (c) { c.hidden = true; });
        } catch (e) {}   // réseau coupé : l'abonnement est refait à la prochaine visite
    }
    function inviter() {
        var f = document.querySelector('[data-push-invite]');
        if (!f || f.dataset.pret) return;
        f.dataset.pret = '1';
        if (possible && Notification.permission === 'granted') {
            verifier(f).catch(function () { document.querySelectorAll('[data-push]').forEach(function (c) { c.hidden = false; }); });
            return;
        }
        if (f.dataset.discret === '1' || patiente()) return;
        if (possible) {
            if (Notification.permission === 'denied') return;   // refusé : le navigateur interdit de redemander
            if (chromium) { setTimeout(function () { quandLibre(f, function () { demander(f); }); }, 1500); return; }
            document.addEventListener('click', function toucher(e) {
                // Un lien ou un envoi de formulaire quitterait la page et fermerait la question.
                if (occupe() || e.target.closest('a[href], [type=submit], [data-push]')) return;
                document.removeEventListener('click', toucher);
                demander(f);
            });
            return;
        }
        if (document.getElementById('chat')) return;   // la discussion a son propre rappel, en haut
        // iPhone : Apple n'autorise les notifications que pour l'application posée sur l'écran d'accueil.
        if (iphone && !window.navigator.standalone) setTimeout(function () { quandLibre(f, function () { f.hidden = false; }); }, 1800);
    }

    document.addEventListener('click', function (e) {
        var f = e.target.closest('[data-push-invite]');
        if (!f || !e.target.closest('[data-push-oui], [data-push-non]')) return;
        plusTard(3);
        f.hidden = true;
        var aide = document.getElementById('aide-installer-iphone');
        if (e.target.closest('[data-push-oui]') && aide && aide.showModal) aide.showModal();
    });

    /**
     * Message envoyé dans une discussion : le meilleur moment pour la question du téléphone, la personne attend une réponse.
     * À appeler pendant le toucher (Safari l'exige). Une fois par visite, même si la question avait été ignorée ailleurs.
     */
    window.ctPushDiscussion = function () {
        var f = document.querySelector('[data-push-invite]');
        if (!f || !possible || Notification.permission !== 'default') return;
        try { if (sessionStorage.getItem('ct-push-chat')) return; sessionStorage.setItem('ct-push-chat', '1'); } catch (e) { return; }
        Notification.requestPermission().then(function (r) {
            if (r !== 'granted') return;
            return verifier(f).then(function () { document.querySelectorAll('[data-push]').forEach(function (c) { c.hidden = true; }); });
        }).catch(function () {});
    };

    function demarrer() { preparer(); inviter(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', demarrer); else demarrer();
    document.addEventListener('livewire:navigated', demarrer);
})();
