/*
 * CotaTrans · lecture de texte dans le navigateur (OCR Tesseract.js 7 et pdf.js 5, hébergés sur le site).
 * Rien n'est envoyé à un service extérieur. Sert aux reçus Wave et à l'import d'affiches / de PDF dans l'admin.
 */
(function () {
    const BASE = '/vendor/tesseract/';
    let chargement = null;
    let travailleur = null;

    function charger() {
        if (window.Tesseract) return Promise.resolve(window.Tesseract);
        if (chargement) return chargement;
        chargement = new Promise((ok, ko) => {
            const s = document.createElement('script');
            s.src = BASE + 'tesseract.min.js';
            s.onload = () => (window.Tesseract ? ok(window.Tesseract) : ko(new Error('OCR indisponible')));
            s.onerror = () => { chargement = null; ko(new Error('Chargement de l’OCR impossible')); };
            document.head.appendChild(s);
        });
        return chargement;
    }

    async function worker(progres) {
        const T = await charger();
        if (!travailleur) {
            travailleur = await T.createWorker('fra', 1, {
                workerPath: BASE + 'worker.min.js',
                corePath: BASE + 'core',
                langPath: BASE + 'lang',
                gzip: true,
                logger: (m) => { if (m.status === 'recognizing text' && progres) progres(m.progress); },
            });
        }
        return travailleur;
    }

    /** Image réduite (max 2000 px) et deux versions contrastées : texte sombre sur clair, texte clair sur sombre. */
    async function variantes(fichier) {
        const img = await createImageBitmap(fichier);
        const e = Math.min(1, 2000 / Math.max(img.width, img.height));
        const w = Math.round(img.width * e), h = Math.round(img.height * e);
        const base = document.createElement('canvas');
        base.width = w; base.height = h;
        base.getContext('2d').drawImage(img, 0, 0, w, h);
        const pixels = base.getContext('2d').getImageData(0, 0, w, h);
        const version = (fn) => {
            const c = document.createElement('canvas'); c.width = w; c.height = h;
            const x = c.getContext('2d'), d = new ImageData(new Uint8ClampedArray(pixels.data), w, h);
            for (let i = 0; i < d.data.length; i += 4) {
                const v = fn(d.data[i], d.data[i + 1], d.data[i + 2]);
                d.data[i] = d.data[i + 1] = d.data[i + 2] = v;
            }
            x.putImageData(d, 0, 0);
            return c;
        };
        return [
            base,
            version((r, g, b) => (Math.min(r, g, b) < 140 ? 0 : 255)),   // texte noir ou rouge sur fond clair
            version((r, g, b) => (Math.max(r, g, b) > 200 ? 0 : 255)),   // texte blanc sur fond sombre
        ];
    }

    /** Lit une image : renvoie les lignes {texte, hauteur, confiance} de tous les passages. */
    async function lireImage(fichier, progres) {
        const w = await worker();
        const lignes = [];
        const images = await variantes(fichier);
        const passages = [[images[0], '3'], [images[0], '11'], [images[1], '11'], [images[2], '11']];
        for (let i = 0; i < passages.length; i++) {
            await w.setParameters({ tessedit_pageseg_mode: passages[i][1] });
            const r = await w.recognize(passages[i][0], {}, { blocks: true, text: true });
            (r.data.blocks || []).forEach((b) => b.paragraphs.forEach((p) => p.lines.forEach((l) => {
                const t = l.text.trim();
                if (t && l.confidence > 45) lignes.push({ texte: t, hauteur: l.bbox.y1 - l.bbox.y0, confiance: l.confidence, y: l.bbox.y0 });
            })));
            if (progres) progres((i + 1) / passages.length);
        }
        return lignes;
    }

    /** Texte simple d'une image (reçu Wave). */
    async function texteImage(fichier, progres) {
        const w = await worker(progres);
        await w.setParameters({ tessedit_pageseg_mode: '3' });
        const r = await w.recognize(fichier);
        return r.data.text;
    }

    /** PDF → texte qui garde les colonnes (comme « pdftotext -layout »). */
    async function lirePdf(fichier) {
        const pdfjs = await import('/vendor/pdfjs/pdf.min.mjs');
        pdfjs.GlobalWorkerOptions.workerSrc = '/vendor/pdfjs/pdf.worker.min.mjs';
        const doc = await pdfjs.getDocument({ data: await fichier.arrayBuffer() }).promise;
        const pages = [];
        for (let n = 1; n <= doc.numPages; n++) {
            const page = await doc.getPage(n);
            const items = (await page.getTextContent()).items.filter((it) => it.str.trim() !== '');
            const parLigne = new Map();
            items.forEach((it) => {
                const y = Math.round(it.transform[5] / 3) * 3;
                if (!parLigne.has(y)) parLigne.set(y, []);
                parLigne.get(y).push(it);
            });
            const largeur = 5;   // ~ largeur d'un caractère en points (police 10)
            const lignes = [...parLigne.entries()].sort((a, b) => b[0] - a[0]).map(([, its]) => {
                its.sort((a, b) => a.transform[4] - b.transform[4]);
                let s = '';
                its.forEach((it) => {
                    const col = Math.round(it.transform[4] / largeur);
                    if (s.length < col) s += ' '.repeat(col - s.length);
                    else if (s.length) s += ' ';
                    s += it.str;
                });
                return s;
            });
            pages.push(lignes.join('\n'));
        }
        return pages.join('\n\f');
    }

    // Lieux d'Abidjan les plus courants : corrige une lecture approximative (« EBIMP » → Stade Ebimpé)
    const LIEUX = [
        ['Stade Olympique Alassane Ouattara d’Ebimpé', /EBIMP|BIMPE|EBIMPE|OLYMPIQUE/],
        ['Stade Félix Houphouët-Boigny', /HOUPH|BOIGNY|F[EÉ]LIX/],
        ['Parc des Expositions d’Abidjan', /PARC DES EXPO|EXPOSITION/],
        ['Palais de la Culture de Treichville', /PALAIS DE LA CULTURE/],
        ['Sofitel Abidjan Hôtel Ivoire', /H[OÔ]TEL IVOIRE|SOFITEL/],
        ['Palais des Sports de Treichville', /PALAIS DES SPORTS/],
        ['Esplanade du Parc des Expositions', /ESPLANADE/],
        ['Marcory Zone 4', /ZONE 4/],
        ['Plateau, Abidjan', /PLATEAU/],
    ];
    const MOIS = { JANV: 1, JAN: 1, FEV: 2, FÉV: 2, FEVR: 2, MARS: 3, AVR: 4, MAI: 5, JUIN: 6, JUIL: 7, AOU: 8, AOÛ: 8, SEPT: 9, SEP: 9, OCT: 10, NOV: 11, DEC: 12, DÉC: 12 };

    /** Devine titre, date, heure et lieu d'une affiche à partir des lignes lues. À vérifier par l'administrateur. */
    function analyserAffiche(lignes) {
        const tout = lignes.map((l) => l.texte.toUpperCase()).join('\n');
        const res = { titre: '', jour: '', heure: '', lieu: '' };

        const md = tout.match(/(\d{1,2})\s*(?:[&©@]|ET)?\s*(?:\d{1,2}\s+)?(JANV?|F[EÉ]VR?|MARS|AVR|MAI|JUIN|JUIL|AO[UÛ]|SEPT?|OCT|NOV|D[EÉ]C)[A-ZÉÛ.]*\s+(20\d{2})/);
        if (md) {
            const m = MOIS[md[2].replace(/\.$/, '')] || MOIS[md[2].slice(0, 3)];
            if (m) res.jour = md[3] + '-' + String(m).padStart(2, '0') + '-' + md[1].padStart(2, '0');
        }
        // heure : en dehors des lignes « billetterie / ouverture »
        const lignesHeure = lignes.filter((l) => !/BILLET|OUVERT|INFOLINE|DEMAIN|PORTES/i.test(l.texte));
        const mh = lignesHeure.map((l) => l.texte.toUpperCase().match(/\b([01]?\d|2[0-3])\s*H\s*([0-5]\d)?\b/)).find(Boolean);
        if (mh) res.heure = mh[1].padStart(2, '0') + ':' + (mh[2] || '00');

        const lieu = LIEUX.find(([, re]) => re.test(tout));
        if (lieu) res.lieu = lieu[0];
        else {
            const l = lignes.find((x) => /STADE|PALAIS|PARC|SALLE|ESPACE|CENTRE|PLAGE|H[OÔ]TEL|INSTITUT/i.test(x.texte));
            if (l) res.lieu = l.texte.replace(/^AU\s+/i, '').replace(/[^\p{L}\d' -].*$/u, '').trim();
        }

        // titre : les plus grandes lignes lisibles qui ne sont ni la date, ni le lieu, ni la billetterie
        const candidats = lignes.filter((l) => l.confiance > 70 && /[A-ZÀ-Ü]{3,}/i.test(l.texte)
            && !/\d{4}|BILLET|OUVERT|TICKET|INFOLINE|EXCLUSIVEMENT|STADE|PALAIS|PARC|@|\bH\d/i.test(l.texte))
            .sort((a, b) => b.hauteur - a.hauteur);
        if (candidats.length) {
            const h = candidats[0].hauteur;
            const vus = new Set();
            res.titre = candidats.filter((l) => l.hauteur > h * 0.7).sort((a, b) => a.y - b.y)
                .map((l) => l.texte.replace(/[^\p{L}\d' &-]/gu, '').trim())
                .filter((t) => t.length >= 2 && !vus.has(t) && vus.add(t)).join(' ').slice(0, 150);
        }
        return res;
    }

    window.CtOcr = { charger, lireImage, texteImage, lirePdf, analyserAffiche };
})();
