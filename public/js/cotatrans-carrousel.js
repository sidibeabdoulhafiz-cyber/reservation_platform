/* CotaTrans · carrousel de l'accueil (Alpine). Chargé dans l'en-tête pour exister avant l'initialisation d'Alpine. */
(function () {
        // Carrousel de l'accueil : défilement automatique (en pause au survol, au toucher, onglet caché ou animations réduites).
        window.ctCarrousel = function (total, delai) {
            return {
                i: 0, pause: window.matchMedia('(prefers-reduced-motion: reduce)').matches, survol: false, minuterie: null,
                get enMarche() { return !this.pause && !this.survol && total > 1; },
                init() {
                    this.minuterie = setInterval(() => { if (this.enMarche && !document.hidden) this.aller(this.i + 1); }, delai * 1000);
                },
                destroy() { clearInterval(this.minuterie); },
                aller(n) {
                    const p = this.$refs.piste;
                    this.i = (n + total) % total;
                    p.scrollTo({ left: this.i * p.clientWidth, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                },
                suivre() { const p = this.$refs.piste; this.i = Math.round(p.scrollLeft / Math.max(1, p.clientWidth)); },
                // Après un glissement du doigt, le défilement automatique reprend 10 secondes plus tard.
                toucher() { this.survol = true; clearTimeout(this._t); this._t = setTimeout(() => this.survol = false, 10000); },
            };
        };
    
})();
