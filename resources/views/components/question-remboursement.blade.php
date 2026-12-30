{{--
    « Avez-vous été remboursé ? » : s'ouvre une seule fois, puis plus jamais d'elle-même (enregistré sur le serveur et sur l'appareil).
    Sur la page d'une réservation à rembourser, le client peut aussi l'ouvrir avec un bouton.
    rescue : un souci ici ne doit jamais empêcher une page de s'afficher.
--}}
@php
    $qr = null; $qrAuto = false; $qa = null; $qv = null;
    if (auth()->check() && ! request()->routeIs('evenements.show', 'controle*', 'conducteur*', 'discussion*', 'reprise', 'remboursement.reponse', 'avis*', 'code.*', 'vip.*')) {
        $qr = rescue(function () {
            if (! request()->routeIs('reservations.show')) {
                return \App\Support\QuestionRemboursement::pour(auth()->user());
            }
            $p = request()->route('reservation');
            $r = $p instanceof \App\Models\Reservation ? $p : \App\Models\Reservation::where('ref', $p)->first();

            return $r && (int) $r->user_id === (int) auth()->id() && $r->remboursementAConfirmer() ? $r : null;
        }, null, false);
        $qrAuto = $qr && rescue(fn () => (bool) \App\Support\QuestionRemboursement::pour(auth()->user())?->is($qr), false, false);
        // Sinon : payé, départ passé, QR code jamais scanné. Même fenêtre, une seule question à la fois.
        if (! $qr) {
            $suivante = rescue(fn () => \App\Support\QuestionAbsence::pour(auth()->user()), null, false);
            $page = request()->routeIs('reservations.show') ? request()->route('reservation') : null;
            $page = is_string($page) ? rescue(fn () => \App\Models\Reservation::where('ref', $page)->first(), null, false) : $page;
            $qa = $page && (int) $page->user_id === (int) auth()->id() && rescue(fn () => \App\Support\QuestionAbsence::concerne($page), false, false) ? $page : ($page ? null : $suivante);
            $qr = $qa;
            $qrAuto = $qa && $suivante?->is($qa);
        }
        // Rien à régler, et il a vraiment voyagé : on lui demande son avis, une fois par événement.
        if (! $qr && ! request()->routeIs('reservations.show')) {
            $qr = $qv = rescue(fn () => \App\Support\QuestionAvis::pour(auth()->user()), null, false);
            $qrAuto = (bool) $qv;
        }
        // Arrivée depuis une notification : la question s'ouvre, même si la fenêtre a déjà été vue.
        $qrForce = $qr && ! $qv && request()->boolean('repondre');
    }
@endphp
@if ($qr)
    <dialog id="question-remb" class="aide-installer q-remb noprint" aria-labelledby="q-remb-titre" data-ref="{{ $qa ? 'abs-' : ($qv ? 'avis-' : '') }}{{ $qr->ref }}-{{ $qr->a_rembourser_at?->timestamp }}{{ $qr->rembourse_at ? '-'.$qr->rembourse_at->timestamp : '' }}" data-auto="{{ $qrAuto || $qrForce ? '1' : '0' }}" @if ($qrForce) data-force="1" @endif
            data-vue="{{ route($qa ? 'absence.vue' : ($qv ? 'avis.fenetre.vue' : 'remboursement.vue'), $qr) }}" data-repondre="{{ route($qa ? 'absence.repondre' : ($qv ? 'avis.fenetre' : 'remboursement.repondre'), $qr) }}">
        <div data-q-question>
        @if ($qv)
            <h2 id="q-remb-titre" tabindex="-1" autofocus>Comment s’est passé votre voyage ?</h2>
            <p><b>{{ $qr->titreAvecDate() }}</b></p>
            <fieldset class="q-etoiles">
                <legend class="q-cache">Votre note</legend>
                <p class="q-mot" aria-live="polite">Touchez une étoile</p>
                <div class="q-rang">
                @foreach ([1 => 'Très déçu', 2 => 'Déçu', 3 => 'Correct', 4 => 'Très bien', 5 => 'Excellent'] as $n => $mot)
                    <label><input type="radio" name="q-note" value="{{ $n }}" data-mot="{{ $mot }}"><x-etoile size="38" /><span>{{ $n }} sur 5 : {{ $mot }}</span></label>
                @endforeach
                </div>
            </fieldset>
            <div data-q-suite hidden>
                <div class="q-boite">
                    <label class="q-titre" for="q-avis-texte" data-q-invite>Qu’est-ce qui vous a plu ?</label>
                    <div class="q-mots" role="group" aria-label="Touchez ce qui correspond">
                        @foreach (['Chauffeur', 'Horaires', 'Confort', 'Accueil', 'Retour'] as $mot)
                            <button type="button" aria-pressed="false" data-q-sujet="{{ $mot }}">{{ $mot }}</button>
                        @endforeach
                    </div>
                    <textarea id="q-avis-texte" rows="3" maxlength="400" autocapitalize="sentences" enterkeyhint="done" data-q-texte></textarea>
                    <small><span>Facultatif</span><span data-q-compte aria-hidden="true">0 / 400</span></small>
                </div>
                <label class="q-accord"><input type="checkbox" data-q-accord> CotaTrans peut afficher mon avis sur son site</label>
            </div>
            <p class="err" data-q-erreur role="alert" hidden></p>
            <button type="button" class="btn btn-block" data-q-reponse="" disabled>Envoyer mon avis</button>
        @elseif ($qa)
            <h2 id="q-remb-titre" tabindex="-1" autofocus>Avez-vous voyagé avec nous ?</h2>
            <p><b>{{ $qr->titreAvecDate() ?: 'Votre réservation' }}</b><br>Réservation {{ $qr->ref }}, payée {{ number_format($qr->montant, 0, ',', ' ') }} FCFA<br>Votre QR code n’a pas été scanné.</p>
            <p class="err" data-q-erreur role="alert" hidden></p>
            <button type="button" class="btn btn-block" data-q-reponse="voyage">Oui, j’ai voyagé</button>
            <button type="button" class="btn btn-ghost btn-block" data-q-reponse="oui" data-q-confirme="Confirmez seulement si l’argent est bien arrivé sur votre compte.">Non, et j’ai été remboursé</button>
            <button type="button" class="btn btn-ghost btn-block" data-q-reponse="non">Non, et je ne suis pas remboursé</button>
        @else
            <h2 id="q-remb-titre" tabindex="-1" autofocus>{{ $qr->rembourse_at ? 'Avez-vous bien reçu votre remboursement ?' : 'Avez-vous été remboursé ?' }}</h2>
            <p><b>{{ $qr->titreAvecDate() ?: 'Votre réservation' }}</b><br>Réservation {{ $qr->ref }} annulée<br>Montant : <b>{{ number_format($qr->montant, 0, ',', ' ') }} FCFA</b>@if ($qr->rembourse_at)<br>Envoyé par CotaTrans, noté le {{ $qr->rembourse_at->format('d/m/Y') }}@if ($qr->rembourse_reference)<br>Référence : {{ $qr->rembourse_reference }}@endif @endif</p>
            <p class="err" data-q-erreur role="alert" hidden></p>
            <button type="button" class="btn btn-block" data-q-reponse="oui" data-q-confirme="Confirmez seulement si l’argent est bien arrivé sur votre compte.">Oui, j’ai reçu l’argent</button>
            @if ($qr->peutAvoirContinue())<button type="button" class="btn btn-ghost btn-block" data-q-reponse="reste" data-q-confirme="Confirmez seulement si vous avez gardé votre voyage : vous ne serez pas remboursé.">J’ai continué avec CotaTrans</button>@endif
            <button type="button" class="btn btn-ghost btn-block" data-q-reponse="non">{{ $qr->rembourse_at ? 'Non, je n’ai rien reçu' : 'Non, pas encore' }}</button>
        @endif
            <button type="button" class="q-plus-tard" data-q-fermer>Fermer</button>
        </div>
        <div data-q-verif hidden>
            <h2 tabindex="-1">Vous confirmez ?</h2>
            <p data-q-verif-texte></p>
            <button type="button" class="btn btn-block" data-q-valider>Oui, je confirme</button>
            <button type="button" class="btn btn-ghost btn-block" data-q-retour>Revenir aux choix</button>
        </div>
        <div data-q-merci hidden>
            <h2 data-q-message role="status"></h2>
            <button type="button" class="btn btn-block" data-q-fermer>Fermer</button>
        </div>
    </dialog>
    <style>
        .q-remb { width: min(420px, calc(100vw - 32px)); color: var(--fg); text-align: center; position: fixed; inset: 0; margin: auto; height: fit-content; max-height: calc(100vh - 32px); max-height: calc(100dvh - 32px - env(safe-area-inset-top) - env(safe-area-inset-bottom)); overflow-y: auto; overscroll-behavior: contain; z-index: 80; }
        .q-remb h2:focus { outline: none; } .q-remb button, .q-remb label { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
        .q-remb h2 { font-size: 1.3rem; margin: 0 0 10px; } .q-remb p { margin: 0 0 16px; line-height: 1.5; } .q-remb .btn + .btn { margin-top: 10px; }
        .q-etoiles { border: 0; margin: 0 0 14px; padding: 0; } .q-remb .q-mot { margin: 0 0 4px; font-weight: 700; color: var(--brand); } .q-rang { display: flex; justify-content: center; }
        .q-etoiles label { position: relative; flex: 0 1 50px; display: grid; place-items: center; min-height: 48px; color: var(--line-strong); cursor: pointer; }
        .q-etoiles label.pleine { color: var(--accent); }
        .q-etoiles label:focus-within:has(:focus-visible) { outline: 3px solid var(--brand); border-radius: 10px; }
        .q-etoiles input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        .q-etoiles span, .q-cache { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        .q-boite { padding: 14px; text-align: left; background: var(--accent-soft); border-radius: 18px; animation: q-monte .28s ease-out; }
        .q-titre { display: block; margin: 0 0 10px; font: 700 17px/1.3 var(--display); color: var(--brand); }
        .q-mots { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
        .q-mots button { min-height: 44px; padding: 0 14px; border: 1.5px solid var(--line-strong); border-radius: 999px; background: #fff; color: var(--brand); font: 600 15px var(--body); cursor: pointer; transition: background .15s, color .15s, border-color .15s, transform .15s; }
        .q-mots button:active { transform: scale(.95); } .q-mots button[aria-pressed=true] { background: var(--brand); border-color: var(--brand); color: #fff; }
        .q-mots button:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
        .q-boite textarea { display: block; width: 100%; box-sizing: border-box; min-height: 92px; padding: 12px 14px; border: 1.5px solid var(--line-strong); border-radius: 14px; background: #fff; color: var(--fg); font: 400 16px/1.45 var(--body); resize: none; -webkit-appearance: none; appearance: none; transition: border-color .15s, box-shadow .15s; }
        .q-boite textarea::placeholder { color: var(--muted); opacity: 1; } .q-boite textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(251, 114, 18, .22); }
        .q-boite small { display: flex; justify-content: space-between; margin-top: 6px; font-size: 13px; color: var(--muted); }
        @keyframes q-monte { from { opacity: 0; transform: translateY(8px); } }
        @media (prefers-reduced-motion: reduce) { .q-boite { animation: none; } .q-mots button, .q-boite textarea { transition: none; } }
        .q-accord { display: flex; gap: 10px; align-items: center; min-height: 44px; margin: 8px 0 12px; text-align: left; font-size: 15px; } .q-accord input { width: 22px; height: 22px; flex: none; }
        .q-plus-tard { min-height: 44px; margin-top: 6px; padding: 0 20px; border: 0; background: none; color: var(--muted); font: 500 15px var(--body); cursor: pointer; }
    </style>
    <script>
        (function () {
            var d = document.getElementById('question-remb');
            if (!d || d.dataset.pret) return;
            d.dataset.pret = '1';
            var memoire = 'ct-remb-' + d.dataset.ref, change = false, choisi = null;
            function vu() { try { return localStorage.getItem(memoire) === '1'; } catch (e) { return false; } }
            function envoyer(url, donnees) {
                return fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, body: JSON.stringify(donnees || {}),
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } })
                    .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
            }
            function ouvrir() { if (d.open) return; if (d.showModal) d.showModal(); else d.setAttribute('open', ''); }
            function fermer() { noterVue(); if (d.close) d.close(); else d.removeAttribute('open'); if (change) location.reload(); }
            // Un seul message à la fois, et jamais pendant que la personne écrit.
            function occupe() {
                var c = document.querySelector('.cookie'), p = document.querySelector('[data-push-invite]'), a = document.activeElement;
                return document.hidden || !!document.querySelector('dialog[open]') || (c && getComputedStyle(c).display !== 'none') || (p && !p.hidden) || (a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName));
            }
            function essayer() {
                if (vu() && !d.dataset.force) return;
                if (occupe()) { setTimeout(essayer, 2000); return; }
                ouvrir();
                // Page quittée aussitôt : la personne n'a rien lu, la question reviendra. Sinon, plus jamais.
                setTimeout(noterVue, 4000);
            }
            var notee = false;
            function noterVue() {
                if (notee) return;
                notee = true;
                try { localStorage.setItem(memoire, '1'); } catch (e) {}
                envoyer(d.dataset.vue).catch(function () {});
            }
            d.addEventListener('cancel', noterVue);
            if (d.dataset.auto === '1') setTimeout(essayer, 1200);

            d.addEventListener('change', function (e) {
                if (e.target.name !== 'q-note') return;
                var b = d.querySelector('[data-q-reponse]');
                b.dataset.qReponse = e.target.value; b.disabled = false;
                d.querySelectorAll('[name=q-note]').forEach(function (n) { n.parentNode.classList.toggle('pleine', +n.value <= +e.target.value); });
                d.querySelector('.q-mot').textContent = e.target.dataset.mot;
                // La question suit la note : on ne demande pas ce qui a plu à un client déçu.
                var n = +e.target.value, m = n >= 4 ? ['Qu’est-ce qui vous a plu ?', 'Ex. : chauffeur prudent, départ à l’heure…']
                    : n === 3 ? ['Que pouvons-nous améliorer ?', 'Ex. : un peu d’attente au départ…'] : ['Qu’est-ce qui n’a pas été ?', 'Racontez-nous, notre équipe lit chaque avis…'];
                d.querySelector('[data-q-invite]').textContent = m[0];
                d.querySelector('[data-q-texte]').placeholder = m[1];
                d.querySelector('[data-q-suite]').hidden = false;
            });
            d.addEventListener('input', function (e) {
                if (e.target.matches('[data-q-texte]')) d.querySelector('[data-q-compte]').textContent = e.target.value.length + ' / 400';
            });
            document.addEventListener('click', function (e) {
                if (e.target.closest('[data-q-ouvrir]')) return ouvrir();
                if (!d.contains(e.target)) return;
                if (e.target.closest('[data-q-fermer]')) return fermer();
                var sujet = e.target.closest('[data-q-sujet]');
                if (sujet) return sujet.setAttribute('aria-pressed', sujet.getAttribute('aria-pressed') !== 'true');
                var verif = d.querySelector('[data-q-verif]'), question = d.querySelector('[data-q-question]');
                if (e.target.closest('[data-q-retour]')) { verif.hidden = true; question.hidden = false; return; }
                var valide = e.target.closest('[data-q-valider]'), b = valide ? choisi : e.target.closest('[data-q-reponse]');
                if (!b) return;
                // Une réponse qui ferme le dossier est toujours demandée deux fois.
                if (b.dataset.qConfirme && !valide) {
                    choisi = b;
                    d.querySelector('[data-q-verif-texte]').textContent = b.dataset.qConfirme;
                    question.hidden = true; verif.hidden = false; verif.querySelector('h2').focus();
                    return;
                }
                verif.hidden = true; question.hidden = false;
                var tous = d.querySelectorAll('[data-q-reponse]'), err = d.querySelector('[data-q-erreur]');
                tous.forEach(function (x) { x.disabled = true; });
                err.hidden = true;
                var donnees = { reponse: b.dataset.qReponse, confirme: !!valide }, texte = d.querySelector('[data-q-texte]');
                if (texte) {
                    var sujets = [].map.call(d.querySelectorAll('[data-q-sujet][aria-pressed=true]'), function (x) { return x.dataset.qSujet; }).join(', ');
                    donnees.texte = [sujets, texte.value.trim()].filter(Boolean).join(' : ');
                    donnees.accord = d.querySelector('[data-q-accord]').checked;
                }
                envoyer(d.dataset.repondre, donnees).then(function (r) {
                    change = !!document.querySelector('[data-q-ouvrir]');
                    try { localStorage.setItem(memoire, '1'); } catch (x) {}
                    d.querySelector('[data-q-message]').textContent = r.message;
                    d.querySelector('[data-q-question]').hidden = true;
                    d.querySelector('[data-q-merci]').hidden = false;
                }).catch(function () {
                    err.textContent = 'Votre réponse n’a pas pu être envoyée. Vérifiez votre connexion et réessayez.';
                    err.hidden = false;
                    tous.forEach(function (x) { x.disabled = false; });
                });
            });
        })();
    </script>
@endif
