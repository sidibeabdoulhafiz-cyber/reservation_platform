/* Abonnement Web Push (clé publique VAPID seulement ; la clé privée reste sur le serveur). */
(function () {
    var b = document.getElementById('btn-push');
    if (!b || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
    b.style.display = '';
    function cle(s) {
        var p = '='.repeat((4 - (s.length % 4)) % 4), r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(r, function (c) { return c.charCodeAt(0); });
    }
    b.addEventListener('click', async function () {
        try {
            if ((await Notification.requestPermission()) !== 'granted') { b.textContent = 'Permission refusée dans le navigateur'; return; }
            var reg = await navigator.serviceWorker.ready;
            var sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cle(b.dataset.cle) });
            var rep = await fetch('/push/abonner', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify(sub.toJSON()),
            });
            b.textContent = rep.ok ? 'Notifications activées sur cet appareil' : 'Échec de l’activation';
        } catch (e) { b.textContent = 'Impossible d’activer sur cet appareil'; }
    });
})();
