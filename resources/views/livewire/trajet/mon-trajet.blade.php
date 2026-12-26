<div class="mt" @if ($data) wire:poll.{{ $data['etat'] === 'en_route' || ($data['etat'] === 'a_venir' && \Illuminate\Support\Carbon::parse($data['departIso'])->lt(now()->addHours(3))) ? '15s' : '60s' }} x-data="monTrajet(@js($data))" x-on:trajet-maj.window="maj($event.detail.data)" @endif>
    @if (! $r)
        <section class="mt-vide">
            <span class="mt-vide-ico"><x-ico name="route" size="34" /></span>
            <h1>Aucun trajet à venir</h1>
            <p>Quand vous aurez un billet payé, vous suivrez ici votre car en direct.</p>
            <a class="btn btn-lg" href="{{ route('home') }}#evenements">Voir les événements</a>
        </section>
    @else
        @if ($this->trajets->count() > 1)
            <div class="chips mt-choix" role="tablist" aria-label="Mes trajets">
                @foreach ($this->trajets as $t)
                    <a href="{{ route('trajet', ['r' => $t->ref]) }}" @class(["chip", "on" => $t->is($r)])>
                        <span><b>{{ \Illuminate\Support\Str::limit($t->depart->evenement?->titre, 22) }}</b><small>{{ $t->depart->depart_at->locale('fr')->translatedFormat('D j M') }}</small></span>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="mt-carte" wire:ignore>
            <div x-ref="carte" class="mt-carte-in"></div>
            <div class="mt-carte-vide" x-show="!aCarte">
                <x-ico name="pin" size="28" />
                <span>{{ $data['arret']['nom'] }}@if ($data['arret']['repere']) · {{ $data['arret']['repere'] }}@endif</span>
            </div>
        </div>

        <section class="mt-sheet" aria-live="polite">
            {{-- 1. Où en est le car --}}
            <div class="mt-tete">
                <div>
                    <p class="mt-ref">Réservation <b class="mono">{{ $data['ref'] }}</b></p>
                    <p class="mt-titre" x-text="titre">{{ $data['etat'] === 'arrive' ? 'Votre car est arrivé' : 'Passage vers '.$data['heureArret'] }}</p>
                    <p class="mt-sous" x-text="sousTitre"></p>
                    <p class="mt-sous mt-moi" x-show="texteCar" x-text="texteCar" x-cloak></p>
                </div>
                <button type="button" class="mt-rafraichir" wire:click="$refresh" aria-label="Actualiser (mis à jour à {{ $data['majA'] }})" title="Mis à jour à {{ $data['majA'] }}">
                    <span wire:loading.class="tourne" wire:target="$refresh">↻</span>
                </button>
            </div>
            <div class="mt-rail" role="img" :aria-label="'Approche du car : ' + Math.round(progres * 100) + ' %'">
                <div class="mt-plein" :style="'width:' + (progres * 100) + '%'"></div>
                <span class="mt-bus" :style="'left:' + (progres * 100) + '%'"><x-ico name="bus" size="14" /></span>
            </div>

            <button type="button" class="mt-dist" x-show="data.etat !== 'arrive' && !suitMoi && data.arret.lat !== null" x-on:click="meLocaliser()"><x-ico name="pin" size="16" /> Voir la distance entre le car et moi</button>
            <x-activer-push style="margin:0" />

            {{-- 2. Le trajet --}}
            <ol class="mt-ligne">
                <li class="mt-l-arret">
                    <span class="mt-l-heure">{{ $data['heureArret'] }}</span>
                    <span class="mt-l-txt"><b>{{ $data['arret']['nom'] }}</b>@if ($data['arret']['repere'])<small>{{ $data['arret']['repere'] }}</small>@endif
                        <small x-show="texteMoi" x-text="texteMoi" class="mt-moi"></small></span>
                </li>
                <li>
                    <span class="mt-l-heure">{{ $data['evenement']['heure'] }}</span>
                    <span class="mt-l-txt"><b>{{ $data['evenement']['lieu'] }}</b><small>{{ $data['evenement']['titre'] }}@if ($data['retour']) · retour {{ $data['retour'] }}@endif</small></span>
                </li>
            </ol>

            {{-- 3. Une action principale --}}
            <a class="btn btn-lg mt-principal" :href="lienArret" target="_blank" rel="noopener"><x-ico name="navigation" size="18" /> Aller à mon arrêt</a>
            @if (\App\Actions\Reservations\ChangerArret::refus($r) === null)<a class="mt-changer" href="{{ route('reservations.show', $r) }}#ramassage">Changer de point de ramassage</a>@endif
            @if ($discussion !== null)
                <a class="btn btn-lg mt-principal mt-ecrire" href="{{ route('discussion', $r->depart_id) }}"><x-ico name="chat" size="18" /> {{ $r->depart->idsControleurs() ? 'Écrire à l’agent de bord' : 'Écrire à l’équipe CotaTrans' }} @if ($discussion)<span class="mt-nb" aria-label="{{ $discussion }} non lu{{ $discussion > 1 ? 's' : '' }}">{{ $discussion }}</span>@endif</a>
            @endif

            {{-- 4. Le car en une ligne + actions discrètes --}}
            <div class="mt-pied">
                @if ($data['vehicule']['existe'])
                    <span class="mt-reco"><span class="mt-pastille" style="background: {{ $data['vehicule']['couleur'] }}"></span>{{ $data['vehicule']['couleurNom'] }}@if ($data['vehicule']['plaque']) · <b class="mono">{{ $data['vehicule']['plaque'] }}</b>@endif</span>
                @else
                    <span class="mt-reco">Véhicule bientôt attribué</span>
                @endif
                <span class="mt-icones">
                    <a x-show="data.car" :href="lienCar" target="_blank" rel="noopener" aria-label="Rejoindre le car" title="Rejoindre le car"><x-ico name="bus" size="18" /></a>
                    <button type="button" x-show="!suitMoi && data.arret.lat !== null" x-on:click="meLocaliser()" aria-label="Ma distance jusqu’à l’arrêt" title="Ma distance"><x-ico name="pin" size="18" /></button>
                </span>
            </div>

            {{-- 5. Le chauffeur, joignable en un geste --}}
            @if ($data['vehicule']['chauffeur'] || $data['vehicule']['tel'])
                @php $telNet = preg_replace('/[^0-9+]/', '', (string) $data['vehicule']['tel']); @endphp
                <div class="mt-chauffeur">
                    <span class="mt-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($data['vehicule']['chauffeur'] ?? 'C', 0, 1)) }}</span>
                    <span class="mt-ch-txt"><b>{{ $data['vehicule']['chauffeur'] ?? 'Équipe CotaTrans' }}</b><small>{{ $data['vehicule']['telQui'] ? ucfirst($data['vehicule']['telQui']) : 'Chauffeur' }} de votre car</small></span>
                    @if ($telNet)
                        @if ($discussion === null)<a href="sms:{{ $telNet }}" class="mt-ch-btn" aria-label="Envoyer un message à {{ $data['vehicule']['telQui'] }}"><x-ico name="chat" size="18" /></a>@endif
                        <a href="tel:{{ $telNet }}" class="mt-ch-btn mt-ch-appel" aria-label="Appeler {{ $data['vehicule']['telQui'] }}"><x-ico name="phone" size="18" /></a>
                    @endif
                </div>
            @endif

            <details class="mt-aide">
                <summary>Reconnaître mon car</summary>
                <div class="mt-aide-in">
                    @if ($data['vehicule']['photoVehicule'])
                        <img src="{{ $data['vehicule']['photoVehicule'] }}" class="mt-photo-veh" alt="Photo de votre car" width="110" height="68" loading="lazy">
                    @elseif ($data['vehicule']['existe'])
                        <img data-vehicule-img data-couleur="{{ $data['vehicule']['couleur'] }}" wire:key="veh-{{ $data['vehicule']['couleur'] }}" alt="" width="110" height="68">
                    @endif
                    <p>Car <b>{{ mb_strtolower($data['vehicule']['couleurNom'] ?? '') }}</b>{{ $data['vehicule']['marque'] ? ', '.$data['vehicule']['marque'] : '' }}@if ($data['vehicule']['plaque']), plaque <b>{{ $data['vehicule']['plaque'] }}</b>@endif.
                        @if ($data['vehicule']['chauffeur'])Chauffeur : {{ $data['vehicule']['chauffeur'] }}.@endif
                        Montrez le QR code de votre <a href="{{ route('reservations.show', $r) }}">billet</a> à la montée.</p>
                </div>
            </details>
        </section>
    @endif

    @once
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
        <script src="{{ asset('js/mon-trajet.js') }}?v={{ @filemtime(public_path('js/mon-trajet.js')) }}"></script>
        <script type="importmap">{"imports":{"three":"{{ asset('vendor/three/three.module.min.js') }}"}}</script>
        <script type="module" src="{{ asset('js/vehicule-3d.js') }}?v={{ @filemtime(public_path('js/vehicule-3d.js')) }}"></script>
    @endonce
    <style>
        .mt { margin: 0 -20px; }
        @media (min-width: 861px) { .mt { max-width: 760px; margin: 16px auto; } .mt-carte { border-radius: 20px; overflow: hidden; } }
        .mt-choix { padding: 10px 16px; }
        .mt-choix .chip span { display: grid; }
        .mt-carte { position: relative; height: 38vh; min-height: 220px; background: #e8edf3; }
        .mt-carte-in { position: absolute; inset: 0; z-index: 0; }
        .mt-carte-vide { position: absolute; inset: 0; display: grid; place-content: center; justify-items: center; gap: 6px; color: var(--brand); text-align: center; padding: 20px; font-weight: 600; }
        .mt-sheet { position: relative; z-index: 2; background: #fff; border-radius: 24px 24px 0 0; margin-top: -24px; padding: 20px 18px 24px; box-shadow: 0 -8px 24px rgba(14, 42, 71, .12); display: grid; gap: 14px; }
        @media (min-width: 861px) { .mt-sheet { border-radius: 20px; margin-top: 12px; } }
        .mt-tete { display: flex; align-items: flex-start; gap: 10px; }
        .mt-tete > div { flex: 1; min-width: 0; }
        .mt-titre { font: 800 1.4rem/1.2 var(--display, inherit); margin: 0; color: var(--fg); }
        .mt-sous { margin: 4px 0 0; color: var(--muted); font-size: 14.5px; }
        .mt-rafraichir { flex: none; width: 36px; height: 36px; border-radius: 50%; border: 1px solid var(--line); background: #fff; color: var(--brand); font-size: 18px; cursor: pointer; }
        .mt-rafraichir .tourne { display: inline-block; animation: mt-tourne .8s linear infinite; }
        @keyframes mt-tourne { to { transform: rotate(360deg); } }
        .mt-rail { position: relative; height: 6px; border-radius: 99px; background: #e6ebf2; margin: 4px 12px 2px; }
        .mt-plein { position: absolute; inset: 0 auto 0 0; border-radius: 99px; background: var(--accent); transition: width 1s ease; }
        .mt-bus { position: absolute; top: 50%; transform: translate(-50%, -50%); width: 26px; height: 26px; border-radius: 50%; background: var(--accent); color: #fff; display: grid; place-items: center; border: 3px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,.25); transition: left 1s ease; }
        .mt-ligne { list-style: none; margin: 0; padding: 0; display: grid; gap: 0; }
        .mt-ligne li { display: grid; grid-template-columns: 52px 18px minmax(0, 1fr); align-items: start; position: relative; padding-bottom: 14px; }
        .mt-ligne li:last-child { padding-bottom: 0; }
        .mt-ligne li::before { content: ''; grid-column: 2; grid-row: 1; justify-self: center; margin-top: 5px; width: 10px; height: 10px; border-radius: 50%; border: 2px solid var(--brand); background: #fff; z-index: 1; }
        .mt-ligne li.mt-l-arret::before { background: var(--accent); border-color: var(--accent); }
        .mt-ligne li:not(:last-child)::after { content: ''; position: absolute; left: 60px; top: 18px; bottom: 0; width: 2px; background: #d9e0ea; }
        .mt-l-heure { grid-column: 1; font: 700 14px var(--body); color: var(--brand); padding-top: 1px; }
        .mt-l-txt { grid-column: 3; display: grid; padding-left: 6px; }
        .mt-l-txt small { color: var(--muted); font-size: 13.5px; }
        .mt-dist { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; min-height: 44px; border-radius: 14px; border: 1px solid rgba(255,255,255,.2); background: rgba(255,255,255,.08); color: #fff; font: 600 14.5px var(--body); cursor: pointer; }
        .mt-moi { color: #1a8f3c !important; font-weight: 600; }
        .mt-principal { width: 100%; justify-content: center; }
        .mt-changer { display: flex; align-items: center; justify-content: center; min-height: 44px; margin-top: 4px; color: #fff; }
        .mt-ecrire, .mt-ecrire:hover { margin-top: 10px; background: #fff; color: var(--brand); box-shadow: none; }
        .mt-nb { min-width: 24px; height: 24px; padding: 0 7px; border-radius: 99px; background: var(--accent); color: #fff; font: 700 13px/24px var(--body); text-align: center; }
        .mt-pied { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-top: 2px; }
        .mt-reco { display: flex; align-items: center; gap: 6px; font-size: 14.5px; min-width: 0; }
        .mt-reco .mono { font-family: ui-monospace, monospace; letter-spacing: .05em; }
        .mt-pastille { display: inline-block; width: 12px; height: 12px; border-radius: 50%; border: 1px solid rgba(0,0,0,.2); flex: none; }
        .mt-icones { display: flex; gap: 8px; flex: none; }
        .mt-icones a, .mt-icones button { width: 40px; height: 40px; border-radius: 50%; border: 1px solid var(--line); background: #fff; color: var(--brand); display: grid; place-items: center; cursor: pointer; }
        .mt-icones .mt-tel { background: #1a8f3c; border-color: #1a8f3c; color: #fff; }
        .mt-aide { border-top: 1px solid var(--line); padding-top: 10px; }
        .mt-aide summary { font-weight: 600; font-size: 14.5px; cursor: pointer; color: var(--brand); }
        .mt-aide-in { display: flex; align-items: center; gap: 12px; margin-top: 8px; font-size: 14px; color: var(--muted); }
        .mt-aide-in img { width: 110px; height: 68px; object-fit: contain; flex: none; }
        .mt-aide-in img.mt-photo-veh { object-fit: cover; border-radius: 10px; }
        .mt-aide-in p { margin: 0; }
        /* Panneau sombre façon application */
        .mt-sheet { background: var(--brand); color: #fff; box-shadow: 0 -10px 30px rgba(12, 65, 115, .3); }
        .mt-ref { margin: 0 0 4px; font-size: 12.5px; color: rgba(255,255,255,.6); letter-spacing: .02em; }
        .mt-ref b { color: #fff; font-family: ui-monospace, monospace; letter-spacing: .06em; }
        .mt-sheet .mt-titre { color: #fff; }
        .mt-sheet .mt-sous, .mt-sheet .mt-l-txt small { color: rgba(255,255,255,.62); }
        .mt-sheet .mt-rafraichir { background: rgba(255,255,255,.08); border-color: rgba(255,255,255,.14); color: #fff; }
        .mt-sheet .mt-rail { background: rgba(255,255,255,.14); }
        .mt-sheet .mt-bus { border-color: var(--brand); }
        .mt-sheet .mt-ligne li::before { background: var(--brand); border-color: rgba(255,255,255,.7); }
        .mt-sheet .mt-ligne li.mt-l-arret::before { background: var(--accent); border-color: var(--accent); }
        .mt-sheet .mt-ligne li:not(:last-child)::after { background: rgba(255,255,255,.18); }
        .mt-sheet .mt-l-heure { color: #ffb37a; }
        .mt-sheet .mt-moi { color: #6ee7a0 !important; }
        .mt-sheet .mt-icones a, .mt-sheet .mt-icones button { background: rgba(255,255,255,.08); border-color: rgba(255,255,255,.14); color: #fff; }
        .mt-sheet .mt-icones .mt-tel { background: #1a8f3c; border-color: #1a8f3c; }
        .mt-sheet .mt-aide { border-top-color: rgba(255,255,255,.12); }
        .mt-sheet .mt-aide summary, .mt-sheet .mt-aide-in a { color: #ffb37a; }
        .mt-sheet .mt-aide-in { color: rgba(255,255,255,.7); }
        .mt-chauffeur { display: flex; align-items: center; gap: 12px; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.1); border-radius: 18px; padding: 10px 12px; }
        .mt-avatar { width: 42px; height: 42px; border-radius: 50%; flex: none; display: grid; place-items: center; background: var(--accent); color: #fff; font-weight: 800; font-size: 17px; }
        .mt-ch-txt { flex: 1; min-width: 0; display: grid; }
        .mt-ch-txt small { color: rgba(255,255,255,.6); font-size: 13px; }
        .mt-ch-btn { width: 42px; height: 42px; border-radius: 50%; flex: none; display: grid; place-items: center; background: rgba(255,255,255,.1); color: #fff; }
        .mt-ch-appel { background: var(--accent); }
        .mt-ch-btn:focus-visible, .mt-sheet a:focus-visible, .mt-sheet button:focus-visible { outline: 2px solid #ffb37a; outline-offset: 2px; }
        .mt-vide { text-align: center; padding: 48px 20px; display: grid; justify-items: center; gap: 10px; }
        .mt-vide-ico { width: 72px; height: 72px; border-radius: 50%; display: grid; place-items: center; background: var(--brand-soft, #eef2f8); color: var(--brand); }
    </style>
</div>
