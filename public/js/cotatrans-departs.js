/*
 * CotaTrans · lecteur de départs dans le navigateur (aucune clé, aucun service extérieur).
 *
 * Même principe que la lecture des reçus Wave (cotatrans-preuve.js) : le texte (OCR d'une image, PDF ou texte collé)
 * est analysé ici pour en sortir des champs précis — départs, arrêts, prix, heures, points de rendez-vous —
 * que l'administrateur vérifie et corrige dans l'aperçu. Le serveur revérifie tout (App\Support\StructureImport).
 *
 * CtDeparts.analyser(texte, { zones: [{nom, prix}], itineraires: [{id, nom, arrets: [nom]}] })
 *   → { blocs: [{ titre, date, departs: [{ nom, arrets: [{ nom, prix, heure, rdv, connu, prixConnu }], itineraire }] }], ignorees: [] }
 */
(function (racine) {
    'use strict';

    const COMMUNES = ['Abobo', 'Adjamé', 'Anyama', 'Attécoubé', 'Bingerville', 'Cocody', 'Koumassi', 'Marcory', 'Plateau',
        'Port-Bouët', 'Songon', 'Treichville', 'Yopougon', 'Grand-Bassam', 'Bassam', 'Dabou', 'Jacqueville', 'Bonoua', 'Assinie',
        'Riviera', 'Angré', 'Deux-Plateaux', 'Williamsville', 'Bouaké', 'Yamoussoukro', 'San-Pédro', 'Daloa', 'Korhogo', 'Abidjan'];
    const MOIS = { janv: 1, jan: 1, fevr: 2, fev: 2, mars: 3, mar: 3, avr: 4, avri: 4, mai: 5, juin: 6, juil: 7, aout: 8, aou: 8, sept: 9, sep: 9, oct: 10, nov: 11, dec: 12 };
    // Mots qui introduisent un point de rendez-vous précis : « Bobo devant le zoo » → arrêt « Bobo », rdv « devant le zoo ».
    const LIEU_PRECIS = /\s(?=(?:devant|en face (?:de|du|des|d')|à côté (?:de|du|des|d')|a cote (?:de|du|des|d')|près (?:de|du|des|d')|pres (?:de|du|des|d')|derrière|derriere|au niveau (?:de|du|des|d')|non loin (?:de|du|d'))\b)/i;
    const PREP_RDV = /^(devant|en face|à côté|a cote|à coté|près|pres|derrière|derriere|au niveau|non loin|sur le|sur la|vers|juste)/i;

    const sansAccents = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '');
    const cle = (s) => sansAccents(s).toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    const propre = (s) => (s || '').replace(/[._…]{3,}|…/g, ' ').replace(/\s+/g, ' ').replace(/^[\s,;:.\-–—•*·_~]+|[\s,;:\-–—•*·_~]+$/g, '').trim();
    /** Emojis et mise en forme WhatsApp (*gras*, _italique_, ~barré~) retirés. */
    const nettoyerLigne = (s) => (s || '').replace(/\p{Extended_Pictographic}|\uFE0F|\u200D/gu, ' ').replace(/(^|\s)[*_~]+|[*_~]+(?=\s|$)/g, '$1');
    /** Ligne de titre générique (« TRANSPORT ALLER - RETOUR », « Départs concert Himra ») : ni zone ni arrêt. */
    const TITRE_GENERIQUE = /\b(transport|aller|retour|navettes|departs|concert|festival|programme|horaires|reservation|reservez|infoline|contact|whatsapp|places limitees)\b/;

    function levenshtein(a, b) {
        if (a === b) return 0;
        const v = Array.from({ length: b.length + 1 }, (_, i) => i);
        for (let i = 1; i <= a.length; i++) {
            let prec = v[0]; v[0] = i;
            for (let j = 1; j <= b.length; j++) {
                const t = v[j];
                v[j] = Math.min(v[j] + 1, v[j - 1] + 1, prec + (a[i - 1] === b[j - 1] ? 0 : 1));
                prec = t;
            }
        }
        return v[b.length];
    }
    /** Ressemblance 0..1 de deux noms (accents, majuscules et ponctuation ignorés ; « Treichvile » ≈ « Treichville »). */
    function ressemblance(a, b) {
        const x = cle(a), y = cle(b);
        if (!x || !y) return 0;
        if (x === y) return 1;
        if (x.split(' ').sort().join(' ') === y.split(' ').sort().join(' ')) return 0.97;
        return 1 - levenshtein(x, y) / Math.max(x.length, y.length);
    }

    // Surnoms courants à Abidjan → commune.
    const SURNOMS = { bobo: 'Abobo', yop: 'Yopougon', yopcity: 'Yopougon', koum: 'Koumassi', treich: 'Treichville', adjam: 'Adjamé', pb: 'Port-Bouët', 'port bouet': 'Port-Bouët', bingue: 'Bingerville', bassam: 'Grand-Bassam' };
    /** Commune officielle (sert à repérer un en-tête). Les surnoms ne servent qu'à nommer un départ (commencePar). */
    const communeDe = (texte) => {
        const k = cle(texte);
        return COMMUNES.find((c) => cle(c) === k) || null;
    };
    const commencePar = (texte) => {
        const k = cle(texte) + ' ';
        return COMMUNES.find((c) => k.startsWith(cle(c) + ' ')) || Object.entries(SURNOMS).find(([s]) => k.startsWith(s + ' '))?.[1] || null;
    };

    /** Montant en francs : « 2 000 F », « 1.500 FCFA », « 2000f », « 3 500 », « Prix : 2000 ». */
    const RE_PRIX = /(?:^|[\s:=(])(\d{1,3}(?:[ .  ]\d{3})+|\d{3,6})\s*(f\s*cfa|fcfa|cfa|f|frs?|francs?|xof)?(?=$|[\s),;.\/])/i;
    /** Heure : « 15h », « 15h30 », « 15H 30 », « 15:30 ». */
    const RE_HEURE = /(?:^|[^\w])([01]?\d|2[0-3])\s*(?:h|H|:)\s*([0-5]\d)?(?=$|[^\d])/;

    function lirePrix(s) {
        const m = s.match(RE_PRIX);
        if (!m) return null;
        const v = parseInt(m[1].replace(/\D/g, ''), 10);
        // Un nombre nu n'est un prix que s'il est plausible (pas « PK18 », « Rosier 4 », « 33e »…).
        if (!m[2] && (v < 100 || v > 100000 || v % 25 !== 0)) return null;
        if (v > 1000000) return null;
        return { valeur: v, brut: m[0] };
    }
    function lireHeure(s) {
        const m = s.match(RE_HEURE);
        if (!m) return null;
        return { valeur: m[1].padStart(2, '0') + ':' + (m[2] || '00'), brut: m[0] };
    }

    /** Date d'un en-tête : « sam. 26 déc. 2026, 14h00 », « jeu. 24 et ven. 25 déc. 2026, 13h00 », « 26/12/2026 à 14h ». */
    function lireDate(s) {
        const t = sansAccents(s).toLowerCase();
        let j, mo, a;
        let m = t.match(/(\d{1,2})(?:\s*(?:er)?)?(?:\s*(?:&|et|au|-)\s*(?:[a-z]+\.?\s*)?\d{1,2})?\s+(janv?|fevr?|mars?|avri?l?|mai|juin|juil|aout?|sept?|oct|nov|dec)[a-z]*\.?\s+(20\d{2})/);
        if (m) { j = +m[1]; mo = MOIS[m[2]] || MOIS[m[2].slice(0, 3)]; a = +m[3]; }
        else if ((m = t.match(/\b(\d{1,2})[\/.-](\d{1,2})[\/.-](20\d{2})\b/))) { j = +m[1]; mo = +m[2]; a = +m[3]; }
        if (!j || !mo || !a) return null;
        const h = lireHeure(s.replace(/\d{1,2}[\/.-]\d{1,2}[\/.-]20\d{2}/, ''));
        return a + '-' + String(mo).padStart(2, '0') + '-' + String(j).padStart(2, '0') + (h ? ' ' + h.valeur : '');
    }

    /** Coupe sur les virgules, points-virgules, « / » et flèches, sauf à l'intérieur des parenthèses. */
    function decouper(texte) {
        const parts = [];
        let prof = 0, cur = '';
        const t = texte.replace(/\s*(?:→|->|=>|➜|➔|⇒|»|—>|–>|>)\s*/g, '\u0001');
        for (const c of t) {
            if (c === '(') prof++;
            if (c === ')') prof = Math.max(0, prof - 1);
            if (prof === 0 && (c === ',' || c === ';' || c === '\u0001' || c === '/')) { parts.push(cur); cur = ''; continue; }
            cur += c;
        }
        parts.push(cur);
        return parts.map((p) => p.trim()).filter(Boolean);
    }

    /** Un fragment → arrêt {nom, prix, heure, rdv}. */
    function arret(fragment) {
        let s = ' ' + fragment.replace(/[«»"]/g, ' ') + ' ';
        const p = lirePrix(s); let prix = null;
        if (p) { prix = p.valeur; s = s.replace(p.brut, ' '); }
        const h = lireHeure(s); let heure = null;
        if (h) { heure = h.valeur; s = s.replace(h.brut, ' '); }
        s = s.replace(/\b(?:prix|tarif|ticket|passage|ramassage|heure|à|a)\s*[:=]?\s*$/i, ' ');
        let rdv = null;
        const par = s.match(/\(([^()]*)\)/);
        if (par && PREP_RDV.test(par[1].trim())) { rdv = propre(par[1]); s = s.replace(par[0], ' '); }
        const lp = s.split(LIEU_PRECIS);
        if (lp.length > 1 && propre(lp[0])) { rdv = propre([rdv, ...lp.slice(1)].filter(Boolean).join(', ')); s = lp[0]; }
        let nom = propre(s.replace(/^\s*(?:\d{1,2}\s*[.)°-]|[-•*·►▶➤✓✔]+)\s*/, ''));
        if (nom && nom === nom.toLowerCase()) nom = nom.charAt(0).toUpperCase() + nom.slice(1);
        return { nom, prix, heure, rdv };
    }

    function nouveauDepart(nom) { return { nom: nom || '', arrets: [], prixDefaut: null }; }

    /** Texte libre (WhatsApp, notes, OCR d'affiche). */
    function libre(lignes, ignorees) {
        const departs = [];
        let cur = null, prixGlobal = null, dernier = null;
        const fermer = () => { if (cur && cur.arrets.length) departs.push(cur); cur = null; dernier = null; };

        for (const brute0 of lignes) {
            const brute = nettoyerLigne(brute0);
            const l = propre(brute.replace(/^\s*(?:[-•*·►▶➤✓✔]+|\d{1,2}[.)])\s+/, ''));
            if (!l) { fermer(); continue; }
            const k = cle(l);

            // « Destination : Parc des expositions », « Arrivée … », « Lieu … » : pas un arrêt de ramassage.
            if (/^(destination|arrivee|direction|lieu de l evenement|lieu|retour)\b/.test(k)) { ignorees.push(brute.trim()); continue; }
            // Prix commun : « Prix unique : 2 000 F », « Tarif 1500 ».
            const mPrix = l.match(/^(?:prix|tarif|ticket|transport)(?:\s+(?:unique|commun|par personne|aller[- ]retour))?\s*[:=-]?\s*(.+)$/i);
            if (mPrix && lirePrix(' ' + mPrix[1] + ' ') && !decouper(mPrix[1]).some((f) => arret(f).nom.length > 2)) {
                const v = lirePrix(' ' + mPrix[1] + ' ').valeur;
                if (cur) cur.prixDefaut = v; else prixGlobal = v;
                continue;
            }
            // Ligne avec seulement un prix ou une heure : complète l'arrêt précédent.
            const seul = arret(l);
            if (!seul.nom && (seul.prix !== null || seul.heure)) {
                if (dernier) { if (seul.prix !== null && dernier.prix === null) dernier.prix = seul.prix; if (seul.heure && !dernier.heure) dernier.heure = seul.heure; }
                else if (seul.prix !== null) { if (cur) cur.prixDefaut = seul.prix; else prixGlobal = seul.prix; }
                continue;
            }
            // En-tête : « Départ 1 : Abobo », « Ligne Yopougon », « Zone : Cocody », ou une commune seule.
            const mTete0 = l.match(/^(?:d[ée]part|ligne|zone|car|bus|trajet|circuit|itin[ée]raire|navette)\b\s*(n[°o]\.?\s*)?(\d*)\s*([:\-–—]?)\s*(.*)$/i);
            const mTete = mTete0 && (mTete0[2] || mTete0[3] || communeDe(mTete0[4]) || commencePar(mTete0[4])) ? [mTete0[0], mTete0[4]] : null;
            let reste = null;
            if (!mTete && !communeDe(l) && TITRE_GENERIQUE.test(cle(l)) && !lirePrix(' ' + l + ' ') && !lireHeure(l)) { ignorees.push(brute0.trim()); continue; }
            if (mTete) {
                fermer();
                const r = mTete[1] || '';
                const morceaux = decouper(r);
                if (morceaux.length > 1 || (r && (lirePrix(' ' + r + ' ') || lireHeure(r)))) { cur = nouveauDepart(''); reste = r; }
                else { cur = nouveauDepart(propre(r)); continue; }
            } else if (communeDe(l.replace(/[:：]$/, ''))) {
                fermer(); cur = nouveauDepart(communeDe(l.replace(/[:：]$/, ''))); continue;
            } else {
                const deux = l.match(/^([^:]{2,30})\s*:\s*(.+)$/);
                // « Plateau 16h : Cash Center, INSP » : la commune peut porter l'heure ou le prix de tout le trajet.
                const gauche = deux ? arret(deux[1]) : null;
                if (deux && !gauche.rdv && communeDe(gauche.nom)) {
                    fermer(); cur = nouveauDepart(communeDe(gauche.nom)); reste = deux[2];
                    if (gauche.prix !== null) cur.prixDefaut = gauche.prix;
                    if (gauche.heure) cur.heurePremier = gauche.heure;
                }
                else if (/^[A-ZÀ-Ü' \-]{3,30}$/.test(l) && l.split(' ').length <= 4 && !lirePrix(' ' + l + ' ')) {
                    // Titre en majuscules sans prix : nouvelle zone de ramassage.
                    fermer(); cur = nouveauDepart(l.charAt(0) + l.slice(1).toLowerCase()); continue;
                }
            }

            const morceaux = decouper(reste ?? l);
            if (!cur) cur = nouveauDepart('');
            for (const f of morceaux) {
                const a = arret(f);
                if (!a.nom) { if (dernier && a.prix !== null && dernier.prix === null) dernier.prix = a.prix; continue; }
                if (a.nom.length < 2 || /^(?:et|ou|puis|ensuite|jusqu.?a)$/i.test(a.nom)) continue;
                cur.arrets.push(a); dernier = a;
            }
        }
        fermer();
        departs.forEach((d) => { if (d.prixDefaut === null) d.prixDefaut = prixGlobal; });
        return departs;
    }

    /**
     * Tableau (PDF mis en page) : colonnes repérées sur l'en-tête « … Zone … Arrêts … (Prix) (Heure) ».
     * Un tableau regroupe un ou plusieurs événements (colonne de gauche : titre puis date) qui partagent TOUTES ses zones.
     */
    function tableau(lignes, ignorees) {
        const tables = [];
        let cols = null, table = null, dep = null;
        const coupe = (l, pos) => {
            pos = Math.min(pos, l.length);
            for (let i = pos; i >= Math.max(0, pos - 3); i--) if (i === 0 || l[i - 1] === ' ') return i;
            const e = l.indexOf(' ', pos); return e < 0 ? l.length : e;
        };

        for (const l of lignes) {
            if (/zone/i.test(l) && /arr[êe]ts?/i.test(l)) {
                const p = (re) => { const m = l.search(re); return m < 0 ? null : m; };
                cols = { zone: p(/zone/i), arrets: p(/arr[êe]ts?/i), prix: p(/prix|tarif/i), heure: p(/heure|horaire/i) };
                if (cols.zone === null || cols.arrets === null) { cols = null; continue; }
                table = { gauche: [], departs: [] }; tables.push(table); dep = null;
                continue;
            }
            if (!cols) continue;
            if (!l.trim() || /^\s*ramassage\s*$/i.test(l) || /^\s*cotatrans\s*$/i.test(l)) continue;

            const fins = [cols.zone, cols.arrets, cols.prix, cols.heure].filter((x) => x !== null).sort((a, b) => a - b);
            const morceau = (debut) => {
                if (debut === null) return '';
                const a = coupe(l, debut), suivant = fins.find((f) => f > debut);
                const b = suivant === undefined ? l.length : coupe(l, suivant);
                return l.slice(a, Math.max(a, b)).trim();
            };
            const g = l.slice(0, coupe(l, cols.zone)).trim();
            const zone = morceau(cols.zone), arr = morceau(cols.arrets), prix = morceau(cols.prix), heure = morceau(cols.heure);
            if (g) table.gauche.push(g);
            if (zone) {
                dep = nouveauDepart(communeDe(zone) || zone);
                const p = prix && lirePrix(' ' + prix + ' '); if (p) dep.prixDefaut = p.valeur;
                const h = heure && lireHeure(heure); if (h) dep.heureDefaut = h.valeur;
                table.departs.push(dep);
            }
            if (arr && dep) dep.texte = (dep.texte ? dep.texte + ' ' : '') + arr;
            else if (arr) ignorees.push(l.trim());
        }

        const blocs = [];
        for (const t of tables) {
            t.departs.forEach((d) => {
                d.arrets = decouper(d.texte || '').map(arret).filter((a) => a.nom);
                if (d.heureDefaut && d.arrets[0] && !d.arrets[0].heure) d.arrets[0].heure = d.heureDefaut;
                delete d.texte; delete d.heureDefaut;
            });
            // Colonne de gauche : « Titre », puis la date (éventuellement sur plusieurs lignes) ; un nouvel événement suit.
            const evts = [];
            let acc = [];
            for (const g of t.gauche) {
                acc.push(g);
                const txt = acc.join(' ');
                const d = lireDate(txt);
                if (d && / \d{2}:\d{2}$/.test(d)) {
                    const titre = propre(txt.split(/\b(?:lun|mar|mer|jeu|ven|sam|dim)\.?\s+\d|\b\d{1,2}\s+(?:janv?|f[ée]vr?|mars|avr|mai|juin|juil|ao[uû]|sept?|oct|nov|d[ée]c)|\b\d{1,2}[\/.-]\d{1,2}[\/.-]20\d{2}/i)[0]);
                    evts.push({ titre, date: d }); acc = [];
                }
            }
            if (acc.length) evts.push({ titre: propre(acc.join(' ')), date: lireDate(acc.join(' ')) });
            if (!evts.length) evts.push({ titre: '', date: null });
            // Chaque événement du tableau reçoit ses propres copies des zones (modifiables séparément).
            evts.forEach((e) => blocs.push({ titre: e.titre, date: e.date, departs: t.departs.map((d) => JSON.parse(JSON.stringify(d))) }));
        }
        return blocs;
    }

    /** Rapproche chaque arrêt des arrêts déjà connus, complète les prix, propose un itinéraire existant. */
    function rapprocher(departs, ref) {
        const zones = (ref && ref.zones) || [];
        const itins = (ref && ref.itineraires) || [];
        departs.forEach((d) => {
            d.arrets.forEach((a) => {
                let mieux = null, score = 0;
                const essais = [a.nom];
                if (d.nom && !cle(a.nom).includes(cle(d.nom))) essais.push(a.nom + ' ' + d.nom, a.nom + " d'" + d.nom, a.nom + ' de ' + d.nom);
                for (const z of zones) for (const e of essais) { const r = ressemblance(e, z.nom); if (r > score) { score = r; mieux = z; } }
                a.connu = !!(mieux && score >= 0.86);
                if (a.connu) {
                    a.nom = mieux.nom;
                    if (a.prix === null && mieux.prix) { a.prix = mieux.prix; a.prixConnu = true; }
                }
                if (a.prix === null && d.prixDefaut !== null) a.prix = d.prixDefaut;
            });
            if (!d.nom) d.nom = commencePar(d.arrets[0] ? d.arrets[0].nom : '') || (d.arrets[0] ? d.arrets[0].nom : 'Départ');
            // Itinéraire déjà enregistré qui passe par les mêmes arrêts (au moins 80 % en commun, même premier arrêt).
            const noms = d.arrets.map((a) => cle(a.nom));
            let propose = null, meilleur = 0;
            for (const it of itins) {
                const k = (it.arrets || []).map(cle);
                if (!k.length || !noms.length || k[0] !== noms[0]) continue;
                const communs = noms.filter((n) => k.includes(n)).length;
                const s = communs / Math.max(k.length, noms.length);
                if (s >= 0.8 && s > meilleur) { meilleur = s; propose = { id: it.id, nom: it.nom }; }
            }
            d.itineraire = propose;
            if (d.heurePremier && d.arrets[0] && !d.arrets[0].heure) d.arrets[0].heure = d.heurePremier;
            delete d.prixDefaut; delete d.heurePremier;
        });
        return departs;
    }

    function analyser(texte, ref) {
        const t = (texte || '').replace(/\f/g, '\n').replace(/[  \t]/g, ' ').replace(/[’`]/g, "'").replace(/\r/g, '');
        const lignes = t.split('\n');
        const ignorees = [];
        let blocs;
        if (lignes.some((l) => /zone/i.test(l) && /arr[êe]ts?/i.test(l)) && lignes.some((l) => /\S\s{3,}\S/.test(l))) {
            blocs = tableau(lignes, ignorees);
        }
        if (!blocs || !blocs.some((b) => b.departs.length)) {
            const titre = null;
            const date = lignes.map(lireDate).find(Boolean) || null;
            blocs = [{ titre, date, departs: libre(lignes.filter((l) => !lireDate(l) || l.length > 60), ignorees) }];
        }
        blocs.forEach((b) => {
            rapprocher(b.departs, ref);
            b.departs = b.departs.filter((d) => d.arrets.length);
        });
        return { blocs, ignorees };
    }

    const api = { analyser, ressemblance, lireDate, lirePrix, lireHeure, arret, decouper };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    racine.CtDeparts = api;
})(typeof window !== 'undefined' ? window : globalThis);
