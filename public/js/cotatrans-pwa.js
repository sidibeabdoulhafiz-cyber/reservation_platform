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
    var estSafariIos = estIphone && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    var invite = null;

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
        // iPhone : Apple ne propose pas d'invite automatique, on explique la marche à suivre (Safari seulement).
        if (estSafariIos) montrer(true);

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
