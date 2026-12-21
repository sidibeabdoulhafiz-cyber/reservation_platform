/* Notifications sur l'appareil (clé publique VAPID seulement ; la clé privée reste sur le serveur). */
(function () {
    'use strict';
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
                if (iphone) dire(carte, 'Sur iPhone : touchez Partager, puis « Sur l’écran d’accueil ». Ouvrez ensuite CotaTrans depuis cette icône pour activer les notifications.', false);
                return;
            }
            if (Notification.permission === 'denied') { dire(carte, 'Les notifications sont bloquées. Autorisez-les pour ce site dans les réglages de votre navigateur.', false); return; }
            if (Notification.permission === 'granted') {
                // Déjà accepté : l'abonnement est vérifié une fois par visite (autre compte, abonnement renouvelé).
                var fait = false;
                try { fait = sessionStorage.getItem('ct-push') === carte.dataset.cle; } catch (e) {}
                if (!fait) abonner(carte.dataset.cle).then(function () { try { sessionStorage.setItem('ct-push', carte.dataset.cle); } catch (e) {} }).catch(function () { carte.hidden = false; });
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
            dire(carte, 'C’est activé sur cet appareil. Vous serez prévenu à chaque étape.', false);
        } catch (err) { dire(carte, 'L’activation n’a pas marché. Vérifiez votre connexion et réessayez.', true); }
        b.disabled = false;
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', preparer); else preparer();
    document.addEventListener('livewire:navigated', preparer);
})();
