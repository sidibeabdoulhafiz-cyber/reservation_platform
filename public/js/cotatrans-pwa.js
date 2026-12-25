/* CotaTrans : enregistrement du service worker et bouton « Installer l'application ». */
(function () {
    'use strict';

    if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});
        });
    }

    var dejaInstallee = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var ua = navigator.userAgent || '';
    var estIphone = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    // Safari, et Chrome ou Edge depuis iOS 16.4. Pas les pages ouvertes dans Facebook, Instagram ou TikTok.
    var peutPoser = estIphone && /Safari/.test(ua) && !/FBAN|FBAV|Instagram|TikTok|musical_ly|FxiOS|OPiOS/.test(ua);
    var invite = null;

    // Safari n'applique les effets d'appui (:active) que si la page écoute les touchers.
    document.addEventListener('touchstart', function () {}, { passive: true });

    // Retour en arrière sur iPhone : Safari remontre l'ancienne page telle quelle (« à payer » après un paiement). On la recharge.
    window.addEventListener('pageshow', function (e) {
        if (e.persisted && /^\/(reservations|mes-reservations|mon-trajet|reprise|controle)(\/|$)/.test(location.pathname)) location.reload();
    });

    // Application posée sur l'écran d'accueil de l'iPhone : un PDF ouvert à la place de la page n'a pas de bouton retour.
    if (dejaInstallee && estIphone) document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href*="dl=1"]');
        if (a) a.target = '_blank';
    }, true);

    function boutons() { return document.querySelectorAll('[data-installer-app]'); }
    function montrer(oui) { boutons().forEach(function (b) { b.hidden = !oui; }); }

    if (dejaInstallee) { document.addEventListener('DOMContentLoaded', function () { montrer(false); }); return; }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        invite = e;
        montrer(true);
    });
    window.addEventListener('appinstalled', function () { invite = null; montrer(false); });

    document.addEventListener('DOMContentLoaded', function () {
        // iPhone : Apple ne propose pas d'invite automatique, on explique la marche à suivre .
        if (peutPoser) montrer(true);

        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-installer-app]');
            if (!b) return;
            if (invite) {
                invite.prompt();
                invite.userChoice.finally(function () { invite = null; montrer(false); });
            } else if (estIphone) {
                var d = document.getElementById('aide-installer-iphone');
                if (d && d.showModal) d.showModal();
            }
        });

        var fermer = document.querySelector('[data-fermer-installer]');
        if (fermer) fermer.addEventListener('click', function () { document.getElementById('aide-installer-iphone').close(); });
    });
})();
