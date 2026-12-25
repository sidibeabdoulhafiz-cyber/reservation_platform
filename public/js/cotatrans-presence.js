/* Signe de vie : tant que CotaTrans est à l'écran, la personne est « en ligne » dans les discussions. Rien quand l'écran est caché. */
(function () {
    'use strict';
    var url = document.currentScript && document.currentScript.dataset.presence;
    if (!url || window.__ctPresence) return;
    window.__ctPresence = true;
    var ecran = Date.now().toString(36) + Math.random().toString(36).slice(2, 10), minuteur = null, arret = false;
    function envoyer(fin) {
        if (arret) return;
        fetch(url + '?e=' + ecran + (fin ? '&fin=1' : ''), { credentials: 'same-origin', cache: 'no-store', keepalive: true, headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (r.status === 401 || r.status === 404) { arret = true; clearInterval(minuteur); } }).catch(function () {});
    }
    function debut() { clearInterval(minuteur); if (document.hidden) return; envoyer(false); minuteur = setInterval(function () { envoyer(false); }, 25000); }
    function fin() { clearInterval(minuteur); envoyer(true); }
    document.addEventListener('visibilitychange', function () { if (document.hidden) fin(); else debut(); });
    window.addEventListener('pagehide', fin);
    window.addEventListener('pageshow', function (e) { if (e.persisted) debut(); });
    window.addEventListener('online', debut);
    debut();
})();
