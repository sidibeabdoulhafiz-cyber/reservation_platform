@php
    $d = $depart;
    $q = fn ($t) => urlencode($t.', Abidjan, Côte d’Ivoire');
    $enRoute = $d->parti_at && ! $d->arrive_at;
@endphp
<div class="narrow ct" x-data="{
        actif: false, etat: '', montre: null, dernier: 0, point: null, recu: 0, minuteur: null, ecran: null,
        envoyer() { if (!this.point || Date.now() - this.dernier < 14000) return; this.dernier = Date.now(); $wire.position(this.point.latitude, this.point.longitude); this.etat = 'Position envoyée à ' + new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }); },
        async veiller() { try { if (this.actif && 'wakeLock' in navigator && document.visibilityState === 'visible') this.ecran = await navigator.wakeLock.request('screen'); } catch (e) {} },
        demarrer() {
            if (!('geolocation' in navigator)) { this.etat = 'Ce téléphone ne permet pas la localisation.'; return; }
            this.actif = true; this.etat = 'Recherche du GPS…';
            try { localStorage.setItem('ct-partage-{{ $d->id }}', '1'); } catch (e) {}
            this.veiller();
            clearInterval(this.minuteur); this.minuteur = setInterval(() => this.envoyer(), 15000);
            this.montre = navigator.geolocation.watchPosition((p) => {
                this.point = p.coords; this.recu = Date.now(); this.envoyer();
            }, (err) => { if (err.code !== 1) { if (Date.now() - this.recu < 120000) return; this.point = null; this.etat = 'Signal GPS faible, nouvelle recherche…'; return; } this.arreter(); this.etat = 'GPS refusé : autorisez la localisation dans le navigateur.'; },
            { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 });
        },
        arreter() { clearInterval(this.minuteur); this.point = null; if (this.ecran) this.ecran.release().catch(() => {}); this.ecran = null; if (this.montre !== null) navigator.geolocation.clearWatch(this.montre); this.montre = null; this.actif = false; try { localStorage.removeItem('ct-partage-{{ $d->id }}'); } catch (e) {} },
        async partir() { if (!confirm('Prévenir les passagers que vous partez maintenant ?')) return; await $wire.parti(); this.demarrer(); },
        async arriver() { if (!confirm('Prévenir les passagers que vous êtes arrivé ?')) return; await $wire.arrive(); this.arreter(); },
    }" x-on:visibilitychange.document="veiller()" @if ($enRoute) x-init="(() => { try { if (localStorage.getItem('ct-partage-{{ $d->id }}')) demarrer(); } catch (e) {} })()" @endif>
    <a href="{{ route('conducteur.index') }}" class="back"><x-ico name="arrow-left" size="18" /> Mes trajets</a>

    <header class="ct-tete">
        <span @class(['ct-etat', 'route' => $enRoute, 'ok' => $d->arrive_at])>{{ $d->arrive_at ? 'Arrivé à '.$d->arrive_at->format('H\hi') : ($enRoute ? 'En route depuis '.$d->parti_at->format('H\hi') : 'À venir') }}</span>
        <h1>Départ {{ $d->nom }}</h1>
        <p>{{ ucfirst($d->depart_at->locale('fr')->translatedFormat('l j F')) }} · {{ $d->evenement?->titre }}</p>
    </header>

    <div class="ct-chiffres">
        <div><b>{{ $d->depart_at->format('H\hi') }}</b><small>départ</small></div>
        <div><b>{{ $s['vendues'] }}<span>/{{ $s['total'] }}</span></b><small>passagers</small></div>
        <div><b>{{ $d->tarifs->count() }}</b><small>arrêts</small></div>
    </div>

    @if ($enRoute)
        <div class="ct-gps" :class="{ 'on': actif }">
            <span class="ct-gps-point"></span>
            <div>
                <b x-text="actif ? 'Position partagée avec les passagers' : 'Position non partagée'">Position non partagée</b>
                <small x-text="actif ? etat + '. Gardez cette page ouverte.' : (etat || 'Les passagers voient le car approcher de leur arrêt.')"></small>
            </div>
            <button type="button" class="ct-gps-btn" x-show="!actif" x-on:click="demarrer()">Partager</button>
            <button type="button" class="ct-gps-btn off" x-show="actif" x-cloak x-on:click="arreter()">Arrêter</button>
        </div>
    @endif

    <h2 class="ct-titre">Itinéraire</h2>
    <ol class="ct-ligne">
        @forelse ($d->tarifs as $t)
            @php $lieu = trim(($t->point_rdv ? $t->point_rdv.', ' : '').($t->zone?->nom ?? '')); $nb = (int) ($s['parZone'][$t->zone_id] ?? 0); @endphp
            <li>
                <span class="ct-h">{{ $t->heure_ramassage ? substr((string) $t->heure_ramassage, 0, 5) : '—' }}</span>
                <div class="ct-l">
                    <b>{{ $t->zone?->nom }}</b>
                    @if ($t->point_rdv)<small>{{ $t->point_rdv }}</small>@endif
                    <small class="ct-pax {{ $nb ? '' : 'zero' }}">{{ $nb }} passager{{ $nb > 1 ? 's' : '' }}</small>
                </div>
                @php $dest = $t->lat !== null ? $t->lat.','.$t->lng : $q($lieu); @endphp
                <span class="ct-nav">
                    <a href="https://www.google.com/maps/dir/?api=1&destination={{ $dest }}&travelmode=driving" target="_blank" rel="noopener" aria-label="Itinéraire Google Maps vers {{ $t->zone?->nom }}" title="Google Maps"><x-ico name="navigation" size="17" /></a>
                    <a href="https://waze.com/ul?{{ $t->lat !== null ? 'll='.$t->lat.','.$t->lng : 'q='.$q($lieu) }}&navigate=yes" target="_blank" rel="noopener" aria-label="Itinéraire Waze vers {{ $t->zone?->nom }}" title="Waze">W</a>
                </span>
            </li>
        @empty
            <li><div class="ct-l"><small>Aucun arrêt configuré.</small></div></li>
        @endforelse
        <li class="ct-fin">
            <span class="ct-h">{{ $d->evenement?->debut_at?->format('H\hi') }}</span>
            <div class="ct-l"><b>{{ $d->evenement?->lieu }}</b><small>Arrivée · retour {{ $d->retourTexte('H\hi') ?? 'à préciser' }}</small></div>
        </li>
    </ol>

    <div class="ct-action">
        @if ($d->arrive_at)
            <p class="ct-fini">Trajet terminé. Merci !</p>
        @elseif ($enRoute)
            <button type="button" class="btn btn-lg ct-btn vert" x-on:click="arriver()" wire:loading.attr="disabled">Je suis arrivé</button>
        @else
            <button type="button" class="btn btn-lg ct-btn" x-on:click="partir()" wire:loading.attr="disabled">Je pars maintenant</button>
        @endif
        <small>Les passagers sont prévenus automatiquement. Aucun montant n’est affiché ici.</small>
    </div>

    <style>
        .ct { padding-bottom: 150px; }
        .ct-tete { margin: 10px 0 14px; }
        .ct-tete h1 { margin: 8px 0 2px; font-size: 1.7rem; }
        .ct-tete p { margin: 0; color: var(--muted); }
        .ct-etat { display: inline-block; font: 700 12px var(--body); padding: 4px 10px; border-radius: 99px; background: var(--brand-soft, #eef2f8); color: var(--brand); }
        .ct-etat.route { background: var(--accent); color: #fff; }
        .ct-etat.ok { background: #1a8f3c; color: #fff; }
        .ct-chiffres { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-bottom: 14px; }
        .ct-chiffres div { display: grid; text-align: center; padding: 12px 6px; border-radius: 16px; background: #fff; border: 1px solid var(--line); }
        .ct-chiffres b { font: 800 1.4rem var(--display, inherit); color: var(--brand); }
        .ct-chiffres b span { font-size: .9rem; color: var(--muted); font-weight: 600; }
        .ct-chiffres small { color: var(--muted); font-size: 12.5px; }
        .ct-gps { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 16px; background: #fff5ec; border: 1px solid #ffd9b8; margin-bottom: 14px; }
        .ct-gps.on { background: #ecf8f0; border-color: #b6e3c4; }
        .ct-gps div { flex: 1; display: grid; min-width: 0; }
        .ct-gps small { color: var(--muted); font-size: 13px; }
        .ct-gps-point { width: 12px; height: 12px; border-radius: 50%; background: var(--accent); flex: none; }
        .ct-gps.on .ct-gps-point { background: #1a8f3c; box-shadow: 0 0 0 0 rgba(26,143,60,.6); animation: ct-pulse 1.6s infinite; }
        @keyframes ct-pulse { 70% { box-shadow: 0 0 0 10px rgba(26,143,60,0); } 100% { box-shadow: 0 0 0 0 rgba(26,143,60,0); } }
        .ct-gps-btn { border: 0; border-radius: 99px; padding: 8px 14px; font: 700 14px var(--body); background: var(--accent); color: #fff; cursor: pointer; }
        .ct-gps-btn.off { background: #fff; color: var(--fg); border: 1px solid var(--line); }
        .ct-titre { font-size: 1rem; margin: 18px 0 10px; color: var(--muted); text-transform: uppercase; letter-spacing: .06em; }
        .ct-ligne { list-style: none; padding: 0; margin: 0; }
        .ct-ligne li { display: grid; grid-template-columns: 48px 16px minmax(0, 1fr) auto; align-items: start; position: relative; padding-bottom: 16px; }
        .ct-ligne li::before { content: ''; grid-column: 2; grid-row: 1; justify-self: center; margin-top: 5px; width: 10px; height: 10px; border-radius: 50%; background: #fff; border: 2px solid var(--accent); z-index: 1; }
        .ct-ligne li:not(:last-child)::after { content: ''; position: absolute; left: 55px; top: 17px; bottom: 0; width: 2px; background: #d9e0ea; }
        .ct-ligne li.ct-fin::before { border-color: var(--brand); background: var(--brand); }
        .ct-h { font: 700 14px var(--body); color: var(--brand); }
        .ct-l { grid-column: 3; display: grid; padding-left: 8px; min-width: 0; }
        .ct-l small { color: var(--muted); font-size: 13.5px; }
        .ct-pax { color: var(--brand) !important; font-weight: 600; }
        .ct-pax.zero { color: var(--muted) !important; font-weight: 400; }
        .ct-nav { grid-column: 4; display: flex; gap: 6px; }
        .ct-nav a { width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center; border: 1px solid var(--line); background: #fff; color: var(--brand); text-decoration: none; font: 800 14px var(--body); }
        .ct-action { position: fixed; left: 0; right: 0; bottom: calc(64px + env(safe-area-inset-bottom)); z-index: 30; padding: 12px 16px; background: linear-gradient(to top, #fff 80%, rgba(255,255,255,0)); display: grid; gap: 6px; text-align: center; }
        .ct-action small { color: var(--muted); font-size: 12.5px; }
        .ct-btn { width: 100%; max-width: 560px; margin: 0 auto; justify-content: center; }
        .ct-btn.vert { background: #1a8f3c; }
        .ct-fini { margin: 0; font-weight: 700; color: #1a8f3c; }
        @media (min-width: 861px) { .ct-action { position: sticky; bottom: 0; background: linear-gradient(to top, var(--bg, #f5f7fa) 80%, transparent); } .ct { padding-bottom: 30px; } }
    </style>
</div>
