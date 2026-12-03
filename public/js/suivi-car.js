/* Carte de suivi du car (Leaflet + tuiles OpenStreetMap, gratuites). Distances calculées dans le navigateur. */
(function () {
    function km(a, b) {
        const R = 6371, r = (x) => x * Math.PI / 180;
        const dLat = r(b.lat - a.lat), dLng = r(b.lng - a.lng);
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(dLng / 2) ** 2;
        return 2 * R * Math.asin(Math.sqrt(h));
    }
    function dist(k) { return k < 1 ? Math.round(k * 1000 / 10) * 10 + ' m' : k.toFixed(1).replace('.', ',') + ' km'; }
    function min(k, vitesse) { const m = Math.max(1, Math.round(k / vitesse * 60)); return m < 60 ? m + ' min' : Math.floor(m / 60) + ' h ' + (m % 60) + ' min'; }
    function icone(couleur, texte) {
        return L.divIcon({ className: '', iconSize: [34, 34], iconAnchor: [17, 17],
            html: '<div style="width:34px;height:34px;border-radius:50%;background:' + couleur + ';color:#fff;display:grid;place-items:center;font:700 13px system-ui;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.35)">' + texte + '</div>' });
    }

    function suiviCar(init) {
        return {
            data: init, carte: null, mCar: null, mArret: null, mMoi: null, moi: null, suivreMoi: false, montre: null,
            texteCar: '', texteMoi: '',
            init() {
                if (!window.L || (!init.arret && !init.car)) { this.textes(); return; }
                const centre = init.car || init.arret;
                this.carte = L.map(this.$refs.carte, { scrollWheelZoom: false }).setView([centre.lat, centre.lng], 14);
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(this.carte);
                if (init.arret) this.mArret = L.marker([init.arret.lat, init.arret.lng], { icon: icone('#0E2A47', 'A') }).addTo(this.carte).bindPopup('Votre arrêt : ' + init.arret.nom.replace(/[<>&]/g, ''));
                this.maj(init);
            },
            maj(d) {
                this.data = d;
                if (this.carte && d.car) {
                    if (!this.mCar) this.mCar = L.marker([d.car.lat, d.car.lng], { icon: icone('#FB7212', '🚌') }).addTo(this.carte).bindPopup('Votre car');
                    else this.mCar.setLatLng([d.car.lat, d.car.lng]);
                } else if (this.mCar) { this.carte.removeLayer(this.mCar); this.mCar = null; }
                this.textes();
                this.cadrer();
            },
            textes() {
                const d = this.data;
                if (d.car && d.arret) {
                    const k = km(d.car, d.arret);
                    this.texteCar = k < 0.15 ? 'Le car est à votre arrêt !' : 'Le car est à ' + dist(k) + ' de votre arrêt (environ ' + min(k * 1.3, 25) + ').';
                } else if (d.car) this.texteCar = 'Le car est en route.';
                if (this.moi && d.arret) {
                    const k = km(this.moi, d.arret);
                    this.texteMoi = k < 0.05 ? 'Vous êtes à votre arrêt.' : 'Vous êtes à ' + dist(k) + ' de votre arrêt (environ ' + min(k * 1.3, 4.5) + ' à pied).';
                    if (d.car) this.texteMoi += ' Le car est à ' + dist(km(this.moi, d.car)) + ' de vous.';
                }
            },
            cadrer() {
                if (!this.carte) return;
                const pts = [this.mArret, this.mCar, this.mMoi].filter(Boolean).map((m) => m.getLatLng());
                if (pts.length > 1) this.carte.fitBounds(L.latLngBounds(pts), { padding: [40, 40], maxZoom: 16 });
            },
            meLocaliser() {
                if (!('geolocation' in navigator)) { this.texteMoi = 'Votre téléphone ne permet pas la localisation.'; return; }
                this.suivreMoi = true;
                this.montre = navigator.geolocation.watchPosition((p) => {
                    this.moi = { lat: p.coords.latitude, lng: p.coords.longitude };
                    if (this.carte) {
                        if (!this.mMoi) this.mMoi = L.marker([this.moi.lat, this.moi.lng], { icon: icone('#1a8f3c', 'Moi') }).addTo(this.carte);
                        else this.mMoi.setLatLng([this.moi.lat, this.moi.lng]);
                    }
                    this.textes(); this.cadrer();
                }, () => { this.suivreMoi = false; this.texteMoi = 'Localisation refusée. Autorisez-la dans les réglages du navigateur pour voir votre distance.'; },
                { enableHighAccuracy: true, maximumAge: 15000, timeout: 20000 });
            },
            destroy() { if (this.montre !== null) navigator.geolocation.clearWatch(this.montre); },
        };
    }
    window.suiviCar = suiviCar;
    document.addEventListener('alpine:init', () => window.Alpine.data('suiviCar', suiviCar));
})();
