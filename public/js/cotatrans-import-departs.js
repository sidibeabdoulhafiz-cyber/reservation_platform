/*
 * CotaTrans · aperçu modifiable de l'import des départs (administration).
 * Lit les fichiers (CtOcr), analyse le texte (CtDeparts), affiche l'aperçu et envoie la structure corrigée au formulaire.
 */
(function () {

    function ctImportDeparts(config, base) {
        let n = 0;
        const id = () => 'k' + (++n);
        const charger = (src) => new Promise((ok, ko) => { const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = ko; document.head.appendChild(s); });

        return {
            config, survol: false, fichiers: '', etat: '', pct: 0, texte: '', resultat: null, blocChoisi: 0,

            async outils() {
                if (!window.CtDeparts) await charger('/js/cotatrans-departs.js?v=' + (config.v || 1));
                if (!window.CtOcr) await charger('/js/cotatrans-ocr.js?v=' + (config.v || 1));
            },
            async lireFichiers(liste) {
                const fs = [...(liste || [])].filter((f) => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'].includes(f.type) && f.size <= 15 * 1024 * 1024);
                if (!fs.length) { this.etat = 'Fichier non accepté (PDF, JPG, PNG ou WebP, 15 Mo max).'; return; }
                this.fichiers = fs.map((f) => f.name).join(', ');
                try {
                    await this.outils();
                    const morceaux = [];
                    for (let i = 0; i < fs.length; i++) {
                        const f = fs[i];
                        const rang = fs.length > 1 ? ' (' + (i + 1) + '/' + fs.length + ')' : '';
                        if (f.type === 'application/pdf') {
                            this.etat = 'Lecture du PDF' + rang + '…';
                            morceaux.push(await window.CtOcr.lirePdf(f));
                        } else {
                            this.etat = 'Lecture de l’image' + rang + ' : 10 à 40 secondes…'; this.pct = 1;
                            const lignes = await window.CtOcr.lireImage(f, (p) => this.pct = Math.round(p * 100));
                            morceaux.push(this.fusionner(lignes).join('\n'));
                            if (this.config.mode === 'evenement') {
                                const a = window.CtOcr.analyserAffiche(lignes);
                                ['titre', 'jour', 'heure', 'lieu'].forEach((k) => { if (a[k]) this.$wire.$set(base + '.' + k, a[k], false); });
                                if (i === 0) this.$wire.upload('affiche', f, () => {}, () => {});
                            }
                        }
                    }
                    this.pct = 100;
                    this.texte = morceaux.join('\n\n');
                    await this.analyser();
                    this.etat = this.departs().length
                        ? 'Lu. Vérifiez et corrigez l’aperçu ci-dessous (un document flou peut être mal lu).'
                        : 'Aucun arrêt reconnu : corrigez le texte lu (ci-dessous) puis « Analyser le texte », ou saisissez les départs.';
                } catch (e) {
                    this.etat = 'Lecture impossible sur cet appareil : collez le texte ci-dessous.';
                }
            },
            async analyser() {
                await this.outils();
                const r = window.CtDeparts.analyser(this.texte, { zones: this.config.zones, itineraires: this.config.itineraires });
                r.blocs.forEach((b) => b.departs.forEach((d) => { d._id = id(); d.arrets.forEach((a) => { a._id = id(); a.heure = a.heure || ''; }); }));
                if (!r.blocs.length) r.blocs = [{ titre: '', date: null, departs: [] }];
                // Bloc le plus proche de l'événement ouvert (même titre ou même date).
                const e = this.config.evenement || {};
                const k = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
                const i = r.blocs.findIndex((b) => (e.titre && b.titre && (k(e.titre).includes(k(b.titre)) || k(b.titre).includes(k(e.titre)))) || (e.date && b.date && b.date.slice(0, 10) === e.date));
                this.blocChoisi = i >= 0 ? i : 0;
                this.resultat = r;
                if (this.config.mode === 'evenement' && r.blocs[0]) {
                    const b = r.blocs[0];
                    if (b.titre) this.$wire.$set(base + '.titre', b.titre, false);
                    if (b.date) { this.$wire.$set(base + '.jour', b.date.slice(0, 10), false); if (b.date.length > 10) this.$wire.$set(base + '.heure', b.date.slice(11, 16), false); }
                }
                this.sync();
                this.$watch('blocChoisi', () => this.sync());
            },
            /**
             * L'OCR lit l'image en plusieurs passages (texte sombre, texte clair…) : une même ligne revient plusieurs fois,
             * parfois avec une lettre différente (« zoo » / « zo0 »). On garde, à chaque hauteur, la lecture la plus sûre.
             */
            fusionner(lignes) {
                const k = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '');
                const tri = [...lignes].sort((a, b) => a.y - b.y);
                const gardees = [];
                for (const l of tri) {
                    const debut = (g) => k(g.texte).startsWith(k(l.texte)) || k(l.texte).startsWith(k(g.texte));
                    const meme = gardees.find((g) => Math.abs(g.y - l.y) < Math.max(g.hauteur, l.hauteur) * 0.6
                        && (window.CtDeparts.ressemblance(g.texte, l.texte) > 0.55 || debut(g)));
                    if (!meme) { gardees.push({ ...l }); continue; }
                    // Lecture coupée (« Agripac 1 ») : on garde la plus complète ; sinon la plus sûre.
                    if (debut(meme) && k(l.texte).length !== k(meme.texte).length) {
                        if (k(l.texte).length > k(meme.texte).length) Object.assign(meme, l);
                    } else if (l.confiance > meme.confiance) Object.assign(meme, l);
                }
                return gardees.sort((a, b) => a.y - b.y).map((l) => l.texte);
            },
            departs() { return this.resultat ? (this.resultat.blocs[this.blocChoisi] || { departs: [] }).departs : []; },
            compte() {
                const tous = (this.config.mode === 'evenement' && this.resultat ? this.resultat.blocs.flatMap((b) => b.departs) : this.departs()).flatMap((d) => d.arrets);
                return {
                    arrets: tous.length,
                    connus: tous.filter((a) => a.connu).length,
                    nouveaux: tous.filter((a) => !a.connu).length,
                    sansPrix: tous.filter((a) => a.prix === null || a.prix === '').length,
                };
            },
            reconnaitre(a) {
                let mieux = null, score = 0;
                for (const z of this.config.zones) { const r = window.CtDeparts.ressemblance(a.nom, z.nom); if (r > score) { score = r; mieux = z; } }
                a.connu = !!(mieux && score >= 0.86);
                if (a.connu) { a.nom = mieux.nom; if ((a.prix === null || a.prix === '') && mieux.prix) a.prix = mieux.prix; }
            },
            reprendre(d) {
                const it = this.config.itineraires.find((x) => x.id === d.itineraire.id);
                if (!it) return;
                const k = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
                d.arrets.forEach((a) => {
                    const ref = it.details.find((x) => k(x.nom) === k(a.nom));
                    if (ref) { a.prix = ref.prix; if (!a.rdv && ref.rdv) a.rdv = ref.rdv; }
                });
                this.sync();
            },
            ajouterArret(d) { d.arrets.push({ _id: id(), nom: '', prix: d.arrets.length ? d.arrets[d.arrets.length - 1].prix : null, heure: '', rdv: '', connu: false }); },
            ajouterDepart() {
                if (!this.resultat) this.resultat = { blocs: [{ titre: '', date: null, departs: [] }], ignorees: [] };
                this.departs().push({ _id: id(), nom: '', arrets: [{ _id: id(), nom: '', prix: null, heure: '', rdv: '', connu: false }], itineraire: null });
            },
            deplacer(liste, i, sens) { const [x] = liste.splice(i, 1); liste.splice(i + sens, 0, x); this.sync(); },
            /** Envoie la structure corrigée au formulaire (sans aller-retour serveur à chaque frappe). */
            sync() {
                if (!this.resultat) return;
                const propre = (b) => ({ titre: b.titre || null, date: b.date || null, departs: b.departs.map((d) => ({ nom: d.nom, arrets: d.arrets.filter((a) => (a.nom || '').trim()).map((a) => ({ nom: a.nom, prix: a.prix === '' ? null : a.prix, heure: a.heure || null, rdv: a.rdv || null })) })) });
                const blocs = this.config.mode === 'evenement' ? this.resultat.blocs.map(propre) : [propre(this.resultat.blocs[this.blocChoisi] || { departs: [] })];
                this.$wire.$set(base + '.structure', JSON.stringify({ blocs }), false);
                this.$wire.$set(base + '.texte', this.texte, false);
            },
        };
    };
    document.addEventListener('alpine:init', () => window.Alpine.data('ctImportDeparts', ctImportDeparts));
    if (window.Alpine) window.Alpine.data('ctImportDeparts', ctImportDeparts);
})();
