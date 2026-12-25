<div class="controle narrow">
    <header class="page-head">
        <div>
            <p class="kicker" style="margin:0 0 4px">Agent de bord</p>
            <h1>Contrôle des billets</h1>
        </div>
        <a class="btn btn-ghost" href="{{ route('controle.passagers', (int) $departId ? ['depart' => $departId] : []) }}"><x-ico name="users" size="18" /> Mes passagers</a>
    </header>

    <div class="sens" role="radiogroup" aria-label="Sens du contrôle">
        <button type="button" role="radio" aria-checked="{{ $sens === 'aller' ? 'true' : 'false' }}" class="{{ $sens === 'aller' ? 'on' : '' }}" wire:click="$set('sens', 'aller')">
            <x-ico name="arrow-right" size="20" /> <span><b>Aller</b><small>Montée vers l’événement</small></span>
        </button>
        <button type="button" role="radio" aria-checked="{{ $sens === 'retour' ? 'true' : 'false' }}" class="{{ $sens === 'retour' ? 'on retour' : '' }}" wire:click="$set('sens', 'retour')">
            <x-ico name="arrow-left" size="20" /> <span><b>Retour</b><small>Montée après l’événement</small></span>
        </button>
    </div>

    <label class="field" style="margin-bottom:16px">
        Départ contrôlé (véhicule et heure)
        <select wire:model.live="departId">
            <option value="0">{{ $this->departsControlables->isEmpty() ? 'Aucun départ à contrôler en ce moment' : 'Choisir le départ…' }}</option>
            @foreach ($this->departsControlables as $d)
                <option value="{{ $d->id }}">{{ $d->nom }} · {{ $d->evenement?->titre }} · {{ $d->vehicule?->nom ?? 'Véhicule' }}{{ $d->vehicule?->immatriculation ? ' ('.$d->vehicule->immatriculation.')' : '' }} · {{ $d->depart_at->format('d/m H:i') }}</option>
            @endforeach
        </select>
    </label>

    @if ($statut)
        <div class="resultat resultat-{{ $statut }}" role="status" aria-live="assertive">
            <x-ico name="{{ $statut === 'valide' ? 'check-circle' : 'alert' }}" size="30" />
            <div>
                <strong class="res-msg">{{ $message }}</strong>
                @if ($detail)
                    <div class="res-pax">{{ $detail['passager'] ?: 'Passager' }}</div>
                    <div class="res-meta">
                        <span class="mono">{{ $detail['numero'] }}</span>
                        @if ($detail['arret']) · {{ $detail['arret'] }} @endif
                        @if ($detail['siege']) · siège {{ $detail['siege'] }} @endif
                        @if ($detail['evenement']) · {{ $detail['evenement'] }} @endif
                        @if ($detail['jour'] ?? null) · {{ $detail['jour'] }} @endif
                    </div>
                    @if (($detail['sens'] ?? '') !== 'entree')
                        <div class="res-legs">
                            <span @class(['done' => $detail['aller']])>Aller {{ $detail['aller'] ? '✓ '.$detail['aller'] : '—' }}</span>
                            <span @class(['done' => $detail['retour']])>Retour {{ $detail['retour'] ? '✓ '.$detail['retour'] : '—' }}</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endif

    @error('encaisser') <p class="err" role="alert">{{ $message }}</p> @enderror
    @if ($aEncaisser)
        <section class="panel encaisser" aria-label="Encaissement">
            <h2>Encaisser {{ number_format($aEncaisser['montant'], 0, ',', ' ') }} FCFA</h2>
            <p>{{ $aEncaisser['client'] }} · {{ $aEncaisser['places'] }} place{{ $aEncaisser['places'] > 1 ? 's' : '' }} · <span class="mono">{{ $aEncaisser['ref'] }}</span>. Touchez un bouton seulement après avoir reçu l’argent.</p>
            <div class="encaisser-btns">
                @foreach (\App\Actions\Reservations\EncaisserJourJ::MOYENS as $cle => $libelle)
                    <button type="button" class="btn btn-lg" wire:click="encaisser('{{ $cle }}')" wire:loading.attr="disabled" wire:target="encaisser"
                            wire:confirm="Confirmez-vous avoir reçu {{ number_format($aEncaisser['montant'], 0, ',', ' ') }} FCFA ({{ mb_strtolower($libelle) }}) ?">Reçu : {{ mb_strtolower($libelle) }}</button>
                @endforeach
            </div>
        </section>
    @endif

    <div id="lecteur" class="lecteur" aria-label="Caméra" wire:ignore></div>
    <p class="hint" id="camera-aide" wire:ignore>Vise le QR code du billet. La caméra fonctionne sur localhost ou en HTTPS ; sinon, saisis le numéro.</p>

    <form class="panel scan-form" wire:submit="verifier">
        <label class="field" style="margin:0">
            Saisie manuelle du numéro
            <span class="scan-row">
                <input type="text" wire:model="numero" class="scan-input" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="TR-XXXX-XXXX">
                <button class="btn" type="submit">Vérifier</button>
            </span>
        </label>
        @error('numero') <span class="err">{{ $message }}</span> @enderror
    </form>

    @if ((int) $departId)
        @php
            $choisi = $this->departsControlables->firstWhere('id', (int) $departId);
            $aBord = $this->passagers->filter(fn ($b) => $sens === 'retour' ? $b->retour_scanne_at : $b->aller_scanne_at);
        @endphp
        <section class="panel" style="margin-top:16px" aria-label="Passagers du départ">
            <h2 style="font-size:1.1rem">Passagers : {{ $aBord->count() }} à bord sur {{ $this->passagers->count() }}</h2>
            <ul style="list-style:none;margin:0;padding:0;display:grid;gap:6px">
                @foreach ($this->passagers as $b)
                    @php $ok = $sens === 'retour' ? $b->retour_scanne_at : $b->aller_scanne_at; @endphp
                    <li style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid var(--line)">
                        <span>{{ $b->nom_passager ?: 'Passager' }}@if ($b->siege) <small class="muted">· siège {{ $b->siege }}</small>@endif
                            @if ($ou = $choisi?->ramassage((int) $b->reservation?->zone_id, $b->reservation?->zone?->nom))<small class="muted" style="display:block">Monte à {{ $ou }}</small>@endif</span>
                        <span class="badge {{ $ok ? 'payee' : 'a_payer' }}">{{ $ok ? 'À bord' : ($b->reservation?->aEncaisser() ? 'À encaisser' : 'Attendu') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <style>
        .sens { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 16px; }
        .sens button { display: flex; align-items: center; gap: 10px; padding: 14px; border-radius: var(--r); border: 2px solid var(--line); background: #fff; cursor: pointer; text-align: left; font: inherit; color: var(--fg); min-height: 72px; }
        .sens button small { display: block; color: var(--muted); font-size: 13px; }
        .sens button b { font-size: 1.1rem; }
        .sens button.on { border-color: var(--brand); background: var(--brand); color: #fff; }
        .sens button.on small { color: #c9d8ea; }
        .sens button.on.retour { border-color: var(--accent); background: var(--accent); }
        .sens button.on.retour small { color: #fff3ea; }
        .resultat { margin: 0 0 16px; }
        .encaisser { border: 2px solid var(--accent); margin-bottom: 16px; }
        .encaisser h2 { margin: 0 0 6px; }
        .encaisser p { margin: 0 0 14px; }
        .encaisser-btns { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px; }
        .res-msg { font-size: 1.15rem; display: block; }
        .res-pax { font: 700 1.3rem var(--display); color: var(--fg); margin-top: 6px; }
        .res-meta { color: var(--muted); font-size: 14px; margin-top: 2px; }
        .res-legs { display: flex; gap: 8px; margin-top: 10px; }
        .res-legs span { font: 600 13px var(--body); padding: 4px 10px; border-radius: 99px; background: rgba(15,27,45,.06); color: var(--muted); }
        .res-legs span.done { background: var(--ok); color: #fff; }
        .scan-row { display: flex; gap: 8px; }
        .scan-row .btn { flex: none; }
    </style>
</div>

@script
<script>
    const demarrer = () => {
        if (!window.Html5Qrcode) return;
        const zone = document.getElementById('lecteur');
        if (!zone || zone.dataset.ready) return;
        zone.dataset.ready = '1';
        const scanner = new Html5Qrcode('lecteur');
        const aide = (t) => { const a = document.getElementById('camera-aide'); if (a) a.textContent = t; };
        const iphone = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        let dernier = '', quand = 0;
        const lu = (texte) => {
            // Évite de valider dix fois le même QR pendant qu'il reste devant la caméra.
            if (texte === dernier && Date.now() - quand < 4000) return;
            dernier = texte; quand = Date.now();
            if (navigator.vibrate) navigator.vibrate(60);
            $wire.set('numero', texte, false);
            $wire.verifier();
        };
        const options = { fps: 10, qrbox: 220 };
        // Caméra arrière principale. Prendre la dernière de la liste donnait l'ultra grand-angle sur les iPhone à plusieurs objectifs.
        const ouvrir = () => scanner.start({ facingMode: 'environment' }, options, lu).catch((e) => {
            if (/NotAllowed|Permission/i.test(String(e))) throw e;
            return Html5Qrcode.getCameras().then((cameras) => {
                const c = cameras.find((x) => /back|arri[èe]re|rear|environment/i.test(x.label)) || cameras[cameras.length - 1];
                if (!c) throw new Error('aucune');
                return scanner.start(c.id, options, lu);
            });
        });
        const echec = (e) => aide(!window.isSecureContext ? 'Caméra indisponible sans HTTPS. Saisissez le numéro.'
            : /aucune|NotFound/i.test(String(e)) ? 'Aucune caméra détectée. Saisissez le numéro du billet.'
            : iphone ? 'Caméra refusée. Sur iPhone : Réglages, Apps, Safari, Appareil photo, Autoriser. Puis rouvrez cette page, ou saisissez le numéro.'
            : 'Caméra refusée. Autorisez-la ou saisissez le numéro.');
        ouvrir().catch(echec);

        // iPhone : après un appel ou un passage par une autre application, l'image reste figée. On relance la caméra au retour.
        let relance = false;
        document.addEventListener('visibilitychange', async function retour() {
            if (!document.body.contains(zone)) { document.removeEventListener('visibilitychange', retour); return; }
            if (document.visibilityState !== 'visible' || relance) return;
            relance = true;
            await new Promise((r) => setTimeout(r, 600));
            const video = zone.querySelector('video');
            const piste = video?.srcObject?.getVideoTracks?.()[0];
            if (video && (!piste || piste.readyState === 'ended' || piste.muted || video.paused)) {
                try { await scanner.stop(); } catch (e) {}
                await ouvrir().catch(echec);
            }
            relance = false;
        });
    };
    if (!document.getElementById('html5-qrcode-src')) {
        const s = document.createElement('script');
        s.id = 'html5-qrcode-src';
        s.src = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
        s.onload = demarrer;
        document.head.appendChild(s);
    } else {
        demarrer();
    }
</script>
@endscript
