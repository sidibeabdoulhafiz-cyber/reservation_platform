{{--
    « Avez-vous été remboursé ? » : s'ouvre une seule fois, puis plus jamais d'elle-même (enregistré sur le serveur et sur l'appareil).
    Sur la page d'une réservation à rembourser, le client peut aussi l'ouvrir avec un bouton.
    rescue : un souci ici ne doit jamais empêcher une page de s'afficher.
--}}
@php
    $qr = null; $qrAuto = false;
    if (auth()->check() && ! request()->routeIs('evenements.show', 'controle*', 'conducteur*', 'discussion*', 'reprise', 'avis*', 'code.*', 'vip.*')) {
        $qr = rescue(function () {
            if (! request()->routeIs('reservations.show')) {
                return \App\Support\QuestionRemboursement::pour(auth()->user());
            }
            $p = request()->route('reservation');
            $r = $p instanceof \App\Models\Reservation ? $p : \App\Models\Reservation::where('ref', $p)->first();

            return $r && (int) $r->user_id === (int) auth()->id() && $r->remboursement_a_faire && ! $r->rembourse_at ? $r : null;
        }, null, false);
        $qrAuto = $qr && rescue(fn () => (bool) \App\Support\QuestionRemboursement::pour(auth()->user())?->is($qr), false, false);
    }
@endphp
@if ($qr)
    <dialog id="question-remb" class="aide-installer q-remb noprint" aria-labelledby="q-remb-titre" data-ref="{{ $qr->ref }}-{{ $qr->a_rembourser_at?->timestamp }}" data-auto="{{ $qrAuto ? '1' : '0' }}"
            data-vue="{{ route('remboursement.vue', $qr) }}" data-repondre="{{ route('remboursement.repondre', $qr) }}">
        <div data-q-question>
            <h2 id="q-remb-titre">Avez-vous été remboursé ?</h2>
            <p><b>{{ $qr->titreAvecDate() ?: 'Votre réservation' }}</b><br>Réservation {{ $qr->ref }} annulée<br>Montant : <b>{{ number_format($qr->montant, 0, ',', ' ') }} FCFA</b></p>
            <p class="err" data-q-erreur role="alert" hidden></p>
            <button type="button" class="btn btn-block" data-q-reponse="oui">Oui, j’ai reçu l’argent</button>
            <button type="button" class="btn btn-ghost btn-block" data-q-reponse="non">Non, pas encore</button>
            <button type="button" class="q-plus-tard" data-q-fermer>Fermer</button>
        </div>
        <div data-q-merci hidden>
            <h2 data-q-message role="status"></h2>
            <button type="button" class="btn btn-block" data-q-fermer>Fermer</button>
        </div>
    </dialog>
    <style>
        .q-remb { width: min(420px, calc(100vw - 32px)); color: var(--fg); text-align: center; position: fixed; inset: 0; margin: auto; height: fit-content; z-index: 80; }
        .q-remb h2 { font-size: 1.3rem; margin: 0 0 10px; } .q-remb p { margin: 0 0 16px; line-height: 1.5; } .q-remb .btn + .btn { margin-top: 10px; }
        .q-plus-tard { min-height: 44px; margin-top: 6px; padding: 0 20px; border: 0; background: none; color: var(--muted); font: 500 15px var(--body); cursor: pointer; }
    </style>
    <script>
        (function () {
            var d = document.getElementById('question-remb');
            if (!d || d.dataset.pret) return;
            d.dataset.pret = '1';
            var memoire = 'ct-remb-' + d.dataset.ref, change = false;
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
                if (vu()) return;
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

            document.addEventListener('click', function (e) {
                if (e.target.closest('[data-q-ouvrir]')) return ouvrir();
                if (!d.contains(e.target)) return;
                if (e.target.closest('[data-q-fermer]')) return fermer();
                var b = e.target.closest('[data-q-reponse]');
                if (!b) return;
                var tous = d.querySelectorAll('[data-q-reponse]'), err = d.querySelector('[data-q-erreur]');
                tous.forEach(function (x) { x.disabled = true; });
                err.hidden = true;
                envoyer(d.dataset.repondre, { reponse: b.dataset.qReponse }).then(function (r) {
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
