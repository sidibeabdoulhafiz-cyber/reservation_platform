// Tests du lecteur de départs (navigateur). Lancer : node --test tests/js/cotatrans-departs.test.cjs
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
require(path.join(__dirname, '../../public/js/cotatrans-departs.js'));
const C = globalThis.CtDeparts;

const ref = {
    zones: [{ nom: 'Carrefour Azur', prix: 2000 }, { nom: "Mairie d'Abobo", prix: null }, { nom: 'Treichville Gare de Bassam', prix: 2500 }],
    itineraires: [{ id: 7, nom: 'Abobo : Bobo → Agripac', arrets: ['Bobo', 'Carrefour Azur', "Mairie d'Abobo", 'Agripac'] }],
};
const resume = (r) => r.blocs.flatMap((b) => b.departs).map((d) => ({ nom: d.nom, arrets: d.arrets.map((a) => [a.nom, a.prix, a.heure, a.rdv]) }));

test('flèches, point de rendez-vous, prix commun, destination ignorée, itinéraire reconnu', () => {
    const r = C.analyser("Départ 1 : Bobo devant le zoo 16h30 → Carrefour Azur → Mairie d'Abobo → Agripac\nDestination : Parc des expositions\nPrix : 2 000 F", ref);
    const d = r.blocs[0].departs[0];
    assert.equal(d.nom, 'Abobo');
    assert.deepEqual(d.arrets.map((a) => [a.nom, a.prix, a.heure, a.rdv]), [
        ['Bobo', 2000, '16:30', 'devant le zoo'], ['Carrefour Azur', 2000, null, null], ["Mairie d'Abobo", 2000, null, null], ['Agripac', 2000, null, null]]);
    assert.equal(d.itineraire.id, 7);
    assert.deepEqual(r.ignorees, ['Destination : Parc des expositions']);
});

test('message WhatsApp : emojis, gras, une commune par bloc, prix et heure par arrêt, arrêt connu reconnu', () => {
    const t = "🚌 *DEPARTS CONCERT HIMRA* 🚌\nABOBO\n- Bobo devant le zoo : 15h30 - 2000f\n- Carrefour azur 15h40 2000 F\n- Mairie 15h50 1500F\n- Agripac 16h 1 500 FCFA\n\nYOPOUGON\nSiporex (en face de la pharmacie) 15h - 2500\nYopougon Palais 15h15 - 2500";
    assert.deepEqual(resume(C.analyser(t, ref)), [
        { nom: 'Abobo', arrets: [['Bobo', 2000, '15:30', 'devant le zoo'], ['Carrefour Azur', 2000, '15:40', null], ["Mairie d'Abobo", 1500, '15:50', null], ['Agripac', 1500, '16:00', null]] },
        { nom: 'Yopougon', arrets: [['Siporex', 2500, '15:00', 'en face de la pharmacie'], ['Yopougon Palais', 2500, '15:15', null]] },
    ]);
});

test('virgules, tarif unique, pointillés d’affiche, titres génériques ignorés', () => {
    assert.deepEqual(resume(C.analyser('Cocody : Riviera 2, Angré Pétro Ivoire, 9 Kilo\nTarif unique 3000 F', ref)),
        [{ nom: 'Cocody', arrets: [['Riviera 2', 3000, null, null], ['Angré Pétro Ivoire', 3000, null, null], ['9 Kilo', 3000, null, null]] }]);
    const r = C.analyser('TRANSPORT ALLER - RETOUR\nAbobo gendarmerie ...... 2 000F\nSamaké ......... 2000 F', ref);
    assert.deepEqual(resume(r), [{ nom: 'Abobo', arrets: [['Abobo gendarmerie', 2000, null, null], ['Samaké', 2000, null, null]] }]);
    assert.deepEqual(r.ignorees, ['TRANSPORT ALLER - RETOUR']);
});

test('« Carrefour » n’est pas un en-tête « Car », un petit nombre n’est pas un prix', () => {
    const d = C.analyser('Abobo\nCarrefour Samaké\nTerminus PK18\nRosier 4 et 5', { zones: [], itineraires: [] }).blocs[0].departs[0];
    assert.deepEqual(d.arrets.map((a) => [a.nom, a.prix]), [['Carrefour Samaké', null], ['Terminus PK18', null], ['Rosier 4 et 5', null]]);
});

test('PDF CotaTrans lu par pdf.js : 7 événements, zones partagées par tableau, arrêts mal orthographiés rapprochés', () => {
    const r = C.analyser(fs.readFileSync(path.join(__dirname, '../Fixtures/cotatrans_zones_pdfjs.txt'), 'utf8'), ref);
    assert.deepEqual(r.blocs.map((b) => [b.titre, b.date, b.departs.length]), [
        ['Kiff No Beat', '2026-11-28 16:00', 12], ['Beynaud', '2026-12-05 20:00', 12], ['Ariel Sheney', '2026-12-12 10:00', 12],
        ['Tiakola', '2026-12-20 15:00', 12], ['Fally Ipupa', '2026-12-24 13:00', 11], ['Himra', '2026-12-26 14:00', 11],
        ['Mother Africa Festival', '2026-12-27 20:00', 0]]);
    const himra = r.blocs[5];
    assert.deepEqual(himra.departs.map((d) => d.nom).slice(0, 3), ['Abobo', 'Adjamé', 'Cocody']);
    const treich = himra.departs.find((d) => d.nom === 'Treichville').arrets;
    assert.deepEqual(treich.map((a) => [a.nom, a.prix, a.connu]), [['Marche Treichville', null, false], ['Treichville Gare de Bassam', 2500, true]]);
    const yop = himra.departs.find((d) => d.nom === 'Yopougon').arrets[1];
    assert.deepEqual([yop.nom, yop.rdv], ['Saint André', 'À coté de la Cathédrale']);
});

test('dates et prix', () => {
    assert.equal(C.lireDate('sam. 26 déc. 2026, 14h00'), '2026-12-26 14:00');
    assert.equal(C.lireDate('jeu. 24 et ven. 25 déc. 2026, 13h00'), '2026-12-24 13:00');
    assert.equal(C.lireDate('26/12/2026 à 14h30'), '2026-12-26 14:30');
    assert.equal(C.lirePrix(' 1.500 FCFA ').valeur, 1500);
    assert.equal(C.lirePrix(' PK18 '), null);
    assert.ok(C.ressemblance('Treichvile Gare de Bassam', 'Treichville Gare de Bassam') > 0.9);
});

test('la commune peut porter l’heure du trajet : « Plateau 16h : Cash Center, INSP »', () => {
    const r = C.analyser("Cocody : Riviera 2 - 2000F, Angré Pétro Ivoire 2000F, 9 Kilo 2500F\nPlateau 16h : Cash Center, INSP\nPrix 3000", { zones: [], itineraires: [] });
    assert.deepEqual(resume(r), [
        { nom: 'Cocody', arrets: [['Riviera 2', 2000, null, null], ['Angré Pétro Ivoire', 2000, null, null], ['9 Kilo', 2500, null, null]] },
        { nom: 'Plateau', arrets: [['Cash Center', 3000, '16:00', null], ['INSP', 3000, null, null]] },
    ]);
});
