/* Onglet « Mon trajet » : carte OpenStreetMap (Leaflet), approche du car, liens Google Maps.
   Distances et temps calculés dans le téléphone ; la position du passager n'est jamais envoyée. */
(function () {
    function km(a, b) {
        const R = 6371, r = (x) => x * Math.PI / 180;
        const dLat = r(b.lat - a.lat), dLng = r(b.lng - a.lng);
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(dLng / 2) ** 2;
        return 2 * R * Math.asin(Math.sqrt(h));
    }
    const dist = (k) => (k < 1 ? Math.round(k * 100) * 10 + ' m' : k.toFixed(1).replace('.', ',') + ' km');
    const minutes = (k, v) => Math.max(1, Math.round((k * 1.4) / v * 60));   // 1,4 = détours de la route
    const duree = (m) => (m < 60 ? m + ' min' : Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0'));
    const pin = (couleur, html, taille = 36) => L.divIcon({ className: '', iconSize: [taille, taille], iconAnchor: [taille / 2, taille / 2],
        html: '<div style="width:' + taille + 'px;height:' + taille + 'px;border-radius:50%;background:' + couleur + ';color:#fff;display:grid;place-items:center;font:700 12px system-ui;border:3px solid #fff;box-shadow:0 3px 10px rgba(0,0,0,.3)">' + html + '</div>' });
    const BUS = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><rect x="4" y="3" width="16" height="15" rx="3"/><path d="M4 11h16M8 21v-3M16 21v-3"/></svg>';

    window.monTrajet = function (init) {
        return {
            data: init, carte: null, mCar: null, mArret: null, mMoi: null, ligne: null, moi: null, suitMoi: false, montre: null,
            aCarte: false, progres: 0, titre: '', sousTitre: '', texteMoi: '', texteCar: '', lienArret: '#', lienCar: '#', minuteur: null,
            init() {
                this.calculer();
                this.minuteur = setInterval(() => this.calculer(), 30000);
                if (!window.L) return;
                const a = init.arret, c = init.car;
                if ((a && a.lat !== null) || c) {
                    this.aCarte = true;
                    const centre = c || a;
                    this.carte = L.map(this.$refs.carte, { zoomControl: false, attributionControl: true }).setView([centre.lat, centre.lng], 15);
                    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(this.carte);
                    if (a && a.lat !== null) this.mArret = L.marker([a.lat, a.lng], { icon: pin('#0E2A47', 'A') }).addTo(this.carte);
                    this.maj(init);
                }
            },
            maj(d) {
                this.data = d;
                if (this.carte) {
                    if (d.car) {
                        if (!this.mCar) this.mCar = L.marker([d.car.lat, d.car.lng], { icon: pin('#FB7212', BUS, 40), zIndexOffset: 1000 }).addTo(this.carte);
                        else this.mCar.setLatLng([d.car.lat, d.car.lng]);
                        if (this.mArret) {
                            const pts = [[d.car.lat, d.car.lng], [d.arret.lat, d.arret.lng]];
                            if (!this.ligne) this.ligne = L.polyline(pts, { color: '#FB7212', weight: 4, dashArray: '6 8' }).addTo(this.carte);
                            else this.ligne.setLatLngs(pts);
                        }
                    } else {
                        if (this.mCar) { this.carte.removeLayer(this.mCar); this.mCar = null; }
                        if (this.ligne) { this.carte.removeLayer(this.ligne); this.ligne = null; }
                    }
                    this.cadrer();
                }
                this.calculer();
            },
            cadrer() {
                const pts = [this.mArret, this.mCar, this.mMoi].filter(Boolean).map((m) => m.getLatLng());
                if (pts.length > 1) this.carte.fitBounds(L.latLngBounds(pts), { padding: [50, 50], maxZoom: 16 });
                else if (pts.length === 1) this.carte.setView(pts[0], 15);
            },
            calculer() {
                const d = this.data, a = d.arret, c = d.car;
                const aCoord = a && a.lat !== null;
                this.lienArret = aCoord
                    ? 'https://www.google.com/maps/dir/?api=1&destination=' + a.lat + ',' + a.lng + '&travelmode=walking'
                    : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent([a.nom, a.repere, 'Abidjan'].filter(Boolean).join(', '));
                this.lienCar = c ? 'https://www.google.com/maps/dir/?api=1&destination=' + c.lat + ',' + c.lng + '&travelmode=walking' : '#';
                const pres = d.carPres ? ' · près de ' + d.carPres : '';

                if (d.etat === 'arrive') { this.titre = 'Votre car est arrivé'; this.sousTitre = 'Bon événement !'; this.progres = 1; }
                else if (d.etat === 'a_venir') {
                    const m = Math.round((new Date(d.departIso) - new Date()) / 60000);
                    this.titre = 'Passage à votre arrêt vers ' + d.heureArret;
                    this.sousTitre = m > 0 ? 'Départ du car dans ' + duree(m) + '. Le suivi démarre quand le car part.' : 'Le car va bientôt partir.';
                    this.progres = 0;
                } else if (c && aCoord) {
                    // Calcul du serveur (arrêts à faire avant le vôtre compris) : mêmes chiffres que les notifications.
                    const ap = d.approche || {}, k = ap.km ?? km(c, a), cle = 'ct-max:' + d.ref;
                    let max = 0;
                    try { max = Math.max(parseFloat(localStorage.getItem(cle)) || 0, k); localStorage.setItem(cle, String(max)); } catch (e) { max = k; }
                    this.progres = max > 0 ? Math.min(1, Math.max(0.04, 1 - k / max)) : 0.04;
                    if (ap.etat === 'passe') { this.titre = 'Votre car a quitté votre arrêt'; this.sousTitre = 'En route vers ' + (d.evenement.lieu || 'l’événement') + pres; this.progres = 1; }
                    else if (ap.etat === 'sur_place' || k < 0.15) { this.titre = 'Votre car est à votre arrêt'; this.sousTitre = 'Montez vite : montrez votre QR code au chauffeur.'; this.progres = 1; }
                    else { this.titre = 'Votre car arrive dans ' + duree(ap.minutes || minutes(k, 22)); this.sousTitre = 'À ' + dist(k) + ' de votre arrêt' + (ap.avant ? ', ' + ap.avant + ' arrêt' + (ap.avant > 1 ? 's' : '') + ' avant le vôtre' : '') + pres; }
                } else if (c) { this.titre = 'Votre car est en route'; this.sousTitre = (d.carPres ? 'Près de ' + d.carPres : 'Position mise à jour toutes les 15 secondes'); this.progres = 0.3; }
                else { this.titre = 'Votre car est parti'; this.sousTitre = 'Sa position s’affiche dès que le chauffeur la partage.'; this.progres = 0.1; }

                this.texteCar = this.moi && c ? 'Le car est à ' + dist(km(this.moi, c)) + ' de vous.' : '';
                if (this.moi && aCoord) {
                    const k = km(this.moi, a);
                    this.texteMoi = k < 0.05 ? 'Vous êtes à votre arrêt.' : 'Vous êtes à ' + dist(k) + ' de votre arrêt (' + duree(minutes(k, 4.5)) + ' à pied).';
                }
            },
            meLocaliser() {
                if (!('geolocation' in navigator)) { this.texteMoi = 'Votre téléphone ne permet pas la localisation.'; return; }
                this.suitMoi = true;
                this.montre = navigator.geolocation.watchPosition((p) => {
                    this.moi = { lat: p.coords.latitude, lng: p.coords.longitude };
                    if (this.carte) {
                        if (!this.mMoi) this.mMoi = L.marker([this.moi.lat, this.moi.lng], { icon: pin('#1a8f3c', 'Moi', 34) }).addTo(this.carte);
                        else this.mMoi.setLatLng([this.moi.lat, this.moi.lng]);
                        this.cadrer();
                    }
                    this.calculer();
                }, () => { this.suitMoi = false; this.texteMoi = 'Localisation refusée : autorisez-la dans les réglages du navigateur.'; },
                { enableHighAccuracy: true, maximumAge: 15000, timeout: 20000 });
            },
            destroy() { clearInterval(this.minuteur); if (this.montre !== null) navigator.geolocation.clearWatch(this.montre); },
        };
    };
})();
