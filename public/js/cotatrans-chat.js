/*
 * Discussion agent de bord ↔ client. Le message s'affiche tout de suite, part en arrière-plan, et est renvoyé après une coupure
 * (même numéro « uuid » : jamais en double). Les nouveaux messages sont demandés toutes les 2 s pendant l'échange, puis moins
 * souvent, et plus du tout quand l'écran est éteint ou l'onglet caché.
 */
(function () {
    'use strict';
    var chat = document.getElementById('chat');
    if (!chat) return;
    var d = JSON.parse(chat.dataset.donnees);
    var q = function (n) { return chat.querySelector('[data-' + n + ']'); };
    var fil = q('fil'), liste = q('messages'), champ = q('champ'), envoi = q('envoi'), etat = q('etat'), sous = q('sous'), bas = q('bas'), plus = q('plus');
    var connus = {}, dernier = 0, premier = 0, lu = d.lu, aujourdhui = d.aujourdhui;
    var file = [], enCours = false, activite = Date.now(), frappe = 0, presence = 0, minuteur = null, lecture = false, arret = false;
    var memoire = 'ct-chat:' + d.url;

    function garder(cle, v) { try { v ? sessionStorage.setItem(memoire + cle, v) : sessionStorage.removeItem(memoire + cle); } catch (e) {} }
    function repris(cle) { try { return sessionStorage.getItem(memoire + cle) || ''; } catch (e) { return ''; } }
    function numero() {
        var o = crypto.getRandomValues(new Uint8Array(16));
        return Array.prototype.map.call(o, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    }
    function requete(url, donnees) {
        var stop = new AbortController(), t = setTimeout(function () { stop.abort(); }, 15000);
        var h = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (donnees) { h['Content-Type'] = 'application/json'; h['X-CSRF-TOKEN'] = document.querySelector('meta[name=csrf-token]').content; }
        return fetch(url, { method: donnees ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', headers: h, body: donnees ? JSON.stringify(donnees) : undefined, signal: stop.signal })
            .then(function (r) { if (r.ok) return r.json(); var e = new Error(r.status); e.code = r.status; throw e; })
            .finally(function () { clearTimeout(t); });
    }
    function dire(texte, recharger) {
        etat.hidden = !texte;
        etat.textContent = texte || '';
        if (recharger) { var a = document.createElement('a'); a.href = location.href; a.textContent = 'Recharger la page'; etat.append(' ', a); }
    }

    /* ---- Affichage ---- */
    function pres() { return fil.scrollHeight - fil.scrollTop - fil.clientHeight < 120; }
    function descendre() { fil.scrollTop = fil.scrollHeight; bas.hidden = true; bas.classList.remove('neuf'); }
    function nomJour(j) {
        if (j === aujourdhui) return 'Aujourd’hui';
        var x = new Date(j + 'T12:00:00'), a = new Date(aujourdhui + 'T12:00:00');
        return Math.round((a - x) / 864e5) === 1 ? 'Hier' : x.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
    }
    /** Texte seul (jamais de HTML), avec les adresses web cliquables. */
    function remplir(p, texte) {
        texte.split(/(https?:\/\/[^\s<>"]+)/).forEach(function (bout, i) {
            if (i % 2) { var a = document.createElement('a'); a.href = bout; a.target = '_blank'; a.rel = 'noopener nofollow'; a.textContent = bout; p.append(a); } else if (bout) p.append(bout);
        });
    }
    function coche(b, m) {
        var c = b.querySelector('.coche');
        if (!c) return;
        var vu = m.id && m.id <= lu;
        c.textContent = !m.id ? '🕓' : vu ? '✓✓' : '✓';
        c.classList.toggle('lu', !!vu);
        c.setAttribute('aria-label', !m.id ? 'Envoi en cours' : vu ? 'Lu' : 'Envoyé');
    }
    function bulle(m) {
        var b = document.createElement('div'), p = document.createElement('p'), pied = document.createElement('div');
        b.className = 'bulle ' + m.cote;
        b.dataset.uuid = m.uuid; b.dataset.jour = m.jour; b.dataset.id = m.id || '';
        if ((m.auteur && m.auteur !== d.habituel) || m.tous) { var s = document.createElement('span'); s.className = 'qui'; s.textContent = m.tous ? 'Envoyé à tous' : m.auteur; b.append(s); }
        remplir(p, m.texte);
        pied.className = 'pied'; pied.append(m.heure);
        if (m.cote === 'moi') { var c = document.createElement('span'); c.className = 'coche'; pied.append(c); }
        b.append(p, pied);
        coche(b, m);
        return b;
    }
    function jours() {
        liste.querySelectorAll('.chat-jour').forEach(function (x) { x.remove(); });
        var avant = null;
        liste.querySelectorAll('.bulle').forEach(function (b) {
            if (b.dataset.jour !== avant) { var s = document.createElement('div'); s.className = 'chat-jour'; s.textContent = nomJour(b.dataset.jour); b.before(s); avant = b.dataset.jour; }
        });
    }
    /** Ajoute ou met à jour. Renvoie le nombre de messages reçus de l'autre. */
    function ajouter(messages) {
        var recus = 0;
        messages.forEach(function (m) {
            var deja = connus[m.uuid];
            if (m.id) { dernier = Math.max(dernier, m.id); premier = premier ? Math.min(premier, m.id) : m.id; }
            if (deja) {
                if (m.id && !deja.m.id) { deja.b.dataset.id = m.id; deja.b.dataset.jour = m.jour; deja.b.querySelector('.pied').firstChild.data = m.heure; deja.m = m; deja.b.classList.remove('echec'); var r = deja.b.querySelector('.refaire'); if (r) r.remove(); coche(deja.b, m); }
                return;
            }
            var b = bulle(m), apres = null;
            // Dans l'ordre d'enregistrement ; les messages en cours d'envoi restent en bas.
            if (m.id) liste.querySelectorAll('.bulle').forEach(function (x) { if (!apres && (!x.dataset.id || Number(x.dataset.id) > m.id)) apres = x; });
            liste.insertBefore(b, apres);
            connus[m.uuid] = { m: m, b: b };
            if (m.cote === 'autre') recus++;
        });
        jours();
        return recus;
    }
    function lus(n) {
        if (!(n > lu)) return;
        lu = n;
        Object.keys(connus).forEach(function (u) { coche(connus[u].b, connus[u].m); });
    }
    function ouverte(oui) { q('pied').hidden = !oui; q('fini').hidden = oui; }

    /* ---- Envoi : un par un, dans l'ordre ---- */
    function sauver() { garder('file', file.length ? JSON.stringify(file) : ''); }
    function vider() {
        if (enCours || !file.length || arret) return;
        enCours = true;
        var m = file[0];
        requete(d.url, { texte: m.texte, uuid: m.uuid }).then(function (r) {
            file.shift(); sauver(); ajouter([r.message]); dire('');
            enCours = false; vider();
        }).catch(function (e) {
            enCours = false;
            if (e.code === 401 || e.code === 419) { arret = true; dire('Votre session a expiré. Votre message est gardé.', true); return; }
            if (e.code && e.code !== 429 && e.code < 500) { file.shift(); sauver(); echec(m, e.code); vider(); return; }
            dire(e.code === 429 ? 'Vous écrivez très vite. L’envoi reprend dans un instant.' : 'Connexion faible. Votre message part dès que le réseau revient.');
            setTimeout(vider, e.code === 429 ? 10000 : 3000);
        });
    }
    function echec(m, code) {
        var b = connus[m.uuid] && connus[m.uuid].b;
        if (!b) return;
        b.classList.add('echec');
        b.querySelector('.coche').textContent = '!';
        if (code === 403 || code === 404) { sonder(); return; }
        var r = document.createElement('button');
        r.type = 'button'; r.className = 'refaire'; r.textContent = 'Non envoyé. Toucher pour réessayer';
        r.onclick = function () { r.remove(); b.classList.remove('echec'); coche(b, m); file.push(m); sauver(); vider(); };
        b.append(r);
    }
    function envoyer() {
        var texte = champ.value.trim();
        if (!texte) return;
        if (window.ctPushDiscussion) window.ctPushDiscussion();
        var n = new Date(), m = { uuid: numero(), texte: texte, cote: 'moi', heure: ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2), jour: aujourdhui };
        champ.value = ''; garder('brouillon', ''); taille(); frappe = 0; activite = Date.now();
        ajouter([m]); descendre();
        file.push(m); sauver(); vider(); planifier(1000);
    }

    /* ---- Réception ---- */
    function delai() { var t = Date.now() - activite; return t < 60000 ? 2000 : t < 300000 ? 4000 : 10000; }
    function planifier(ms) { clearTimeout(minuteur); if (!arret && !document.hidden) minuteur = setTimeout(sonder, ms === undefined ? delai() : ms); }
    function sonder() {
        if (lecture || arret || document.hidden) return;
        lecture = true;
        var u = d.url + '?apres=' + dernier, maintenant = Date.now();
        if (maintenant - presence > 9000) { u += '&p=1'; presence = maintenant; }
        if (maintenant - frappe < 4000) u += '&ecrit=1';
        requete(u).then(function (r) {
            aujourdhui = r.aujourdhui;
            var enBas = pres(), n = ajouter(r.messages);
            lus(r.lu); ouverte(r.ouverte);
            sous.textContent = r.ecrit ? 'écrit…' : sous.dataset.texte;
            if (n) { activite = Date.now(); if (enBas) descendre(); else { bas.hidden = false; bas.classList.add('neuf'); } }
            if (r.ecrit) activite = Date.now();
            if (!file.length) dire('');
        }).catch(function (e) {
            if (e.code === 401 || e.code === 419) { arret = true; dire('Votre session a expiré.', true); }
            else if (e.code === 404) { arret = true; ouverte(false); }
            else if (e.code !== 429) dire('Connexion faible. Nouvel essai…');
        }).finally(function () { lecture = false; planifier(); });
    }

    /* ---- Champ, clavier, défilement ---- */
    function taille() { champ.style.height = 'auto'; champ.style.height = Math.min(130, Math.max(46, champ.scrollHeight + 3)) + 'px'; envoi.disabled = !champ.value.trim(); }
    champ.addEventListener('input', function () { frappe = activite = Date.now(); garder('brouillon', champ.value); taille(); });
    champ.addEventListener('keydown', function (e) {
        // Ordinateur : Entrée envoie. Téléphone : Entrée va à la ligne, comme dans WhatsApp.
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(pointer: fine)').matches) { e.preventDefault(); envoyer(); }
    });
    // Le clavier du téléphone reste ouvert après l'envoi.
    envoi.addEventListener('mousedown', function (e) { e.preventDefault(); });
    q('form').addEventListener('submit', function (e) { e.preventDefault(); envoyer(); });
    chat.querySelectorAll('[data-rapide]').forEach(function (b) {
        b.addEventListener('click', function () { champ.value = (champ.value.trim() ? champ.value.trim() + ' ' : '') + b.textContent; taille(); garder('brouillon', champ.value); champ.focus(); });
    });
    bas.addEventListener('click', descendre);
    fil.addEventListener('scroll', function () { if (pres()) { bas.hidden = true; bas.classList.remove('neuf'); } else bas.hidden = false; }, { passive: true });
    plus.addEventListener('click', function () {
        plus.disabled = true;
        requete(d.url + '?avant=' + premier).then(function (r) {
            var h = fil.scrollHeight - fil.scrollTop;
            ajouter(r.messages); plus.hidden = !r.plus; fil.scrollTop = fil.scrollHeight - h;
        }).catch(function () { dire('Connexion faible. Réessayez.'); }).finally(function () { plus.disabled = false; });
    });
    // iPhone : le clavier recouvre la page au lieu de la réduire. L'écran suit la partie visible.
    var vv = window.visualViewport;
    function ajuster() {
        if (!vv || vv.scale > 1.01) return;
        var enBas = pres(), clavier = window.innerHeight - vv.height > 120;
        chat.style.height = vv.height + 'px';
        chat.style.top = vv.offsetTop + 'px';
        chat.classList.toggle('clavier', clavier);
        if (enBas) descendre();
    }
    if (vv) { vv.addEventListener('resize', ajuster); vv.addEventListener('scroll', ajuster); }

    document.addEventListener('visibilitychange', function () { if (!document.hidden) { activite = Date.now(); presence = 0; sonder(); vider(); } else clearTimeout(minuteur); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { lecture = false; sonder(); vider(); } });
    window.addEventListener('online', function () { sonder(); vider(); });

    ajouter(d.messages);
    plus.hidden = !d.plus;
    ouverte(d.ouverte);
    try { file = JSON.parse(repris('file') || '[]'); } catch (e) { file = []; }
    ajouter(file);
    champ.value = repris('brouillon');
    taille(); ajuster(); descendre();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(descendre);
    vider(); planifier(500);
})();
