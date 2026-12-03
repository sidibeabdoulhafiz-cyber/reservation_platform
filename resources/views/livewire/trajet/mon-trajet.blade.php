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
            <p class="mt-titre" x-text="titre">{{ $data['etat'] === 'arrive' ? 'Votre car est arrivé' : 'Départ à '.$data['heureArret'] }}</p>
            <p class="mt-sous" x-text="sousTitre"></p>
            <p class="mt-maj">Mis à jour à {{ $data['majA'] }} · <button type="button" wire:click="$refresh" wire:loading.attr="disabled"><span wire:loading.remove wire:target="$refresh">Actualiser</span><span wire:loading wire:target="$refresh">…</span></button></p>

            <div class="mt-suivi" role="img" :aria-label="'Progression : ' + Math.round(progres * 100) + ' %'">
                <div class="mt-rail"><div class="mt-plein" :style="'width:' + (progres * 100) + '%'"></div>
                    <span class="mt-bus" :style="'left:' + (progres * 100) + '%'"><x-ico name="bus" size="16" /></span>
                </div>
                <div class="mt-etapes"><span>Départ</span><span>Votre arrêt</span></div>
            </div>

            {{-- Véhicule et chauffeur, comme dans les applications de VTC --}}
            @if ($data['vehicule']['existe'])
                <div class="mt-vehicule">
                    <div class="mt-v-txt">
                        @if ($data['vehicule']['plaque'])
                            <span class="mt-plaque">{{ $data['vehicule']['plaque'] }}</span>
                        @else
                            <span class="mt-plaque mt-plaque-vide">Plaque bientôt connue</span>
                        @endif
                        <span class="mt-v-nom"><span class="mt-pastille" style="background: {{ $data['vehicule']['couleur'] }}"></span> {{ $data['vehicule']['couleurNom'] }} · {{ $data['vehicule']['marque'] ?: $data['vehicule']['nom'] }}</span>
                    </div>
                    <img data-vehicule-img data-couleur="{{ $data['vehicule']['couleur'] }}" wire:key="veh-{{ $data['vehicule']['couleur'] }}" alt="Car {{ $data['vehicule']['couleurNom'] }}" width="132" height="82">
                </div>
            @else
                <div class="mt-vehicule mt-vehicule-vide"><x-ico name="bus" size="22" /> Le véhicule sera bientôt attribué. Revenez avant le départ.</div>
            @endif

            @if ($data['vehicule']['chauffeur'] || $data['vehicule']['tel'])
                <div class="mt-chauffeur-ligne">
                    @if ($data['vehicule']['photo'])
                        <img src="{{ $data['vehicule']['photo'] }}" alt="" class="mt-photo">
                    @else
                        <span class="mt-photo mt-initiale">{{ mb_strtoupper(mb_substr($data['vehicule']['chauffeur'] ?? 'C', 0, 1)) }}</span>
                    @endif
                    <div>
                        <small>Votre chauffeur</small>
                        <b>{{ $data['vehicule']['chauffeur'] ?? 'Chauffeur CotaTrans' }}</b>
                    </div>
                    @if ($data['vehicule']['tel'])
                        <a class="mt-appel-rond" href="tel:{{ preg_replace('/[^0-9+]/', '', $data['vehicule']['tel']) }}" aria-label="Appeler {{ $data['vehicule']['telQui'] }}" title="Appeler {{ $data['vehicule']['telQui'] }}"><x-ico name="phone" size="20" /></a>
                    @endif
                </div>
            @endif

            <div class="mt-arret">
                <x-ico name="pin" size="20" />
                <div>
                    <b>{{ $data['arret']['nom'] }}</b>
                    <small>{{ $data['arret']['repere'] ? $data['arret']['repere'].' · ' : '' }}passage vers {{ $data['heureArret'] }}</small>
                    <small x-show="texteMoi" x-text="texteMoi" class="mt-moi"></small>
                </div>
            </div>

            <div class="mt-actions">
                <a class="btn mt-btn" :href="lienArret" target="_blank" rel="noopener"><x-ico name="navigation" size="18" /> Aller à mon arrêt</a>
                <a class="btn btn-ghost mt-btn" x-show="data.car" :href="lienCar" target="_blank" rel="noopener"><x-ico name="bus" size="18" /> Rejoindre le car</a>
                <button type="button" class="btn btn-ghost mt-btn" x-show="!suitMoi && data.arret.lat !== null" x-on:click="meLocaliser()"><x-ico name="pin" size="18" /> Ma distance</button>
            </div>

            <details class="mt-aide">
                <summary>Comment retrouver mon car ?</summary>
                <ol>
                    <li>Allez à votre arrêt <b>{{ $data['arret']['nom'] }}</b>@if ($data['arret']['repere']) ({{ $data['arret']['repere'] }})@endif 10 minutes avant {{ $data['heureArret'] }}.</li>
                    <li>Cherchez un car <b>{{ $r->depart->vehicule?->couleurNom() ?? 'CotaTrans' }}</b>@if ($data['vehicule']['plaque']) immatriculé <b>{{ $data['vehicule']['plaque'] }}</b>@endif.</li>
                    <li>Montrez le QR code de votre billet au chauffeur {{ $data['vehicule']['chauffeur'] ? '('.$data['vehicule']['chauffeur'].')' : '' }}.</li>
                </ol>
                <a href="{{ route('reservations.show', $r) }}">Voir mon billet</a>
            </details>
            <p class="mt-note">Position approximative, mise à jour toutes les 15 secondes. Votre position reste sur votre téléphone.</p>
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
        .mt-carte { position: relative; height: 46vh; min-height: 240px; background: #e8edf3; }
        .mt-carte-in { position: absolute; inset: 0; z-index: 0; }
        .mt-carte-vide { position: absolute; inset: 0; display: grid; place-content: center; justify-items: center; gap: 6px; color: var(--brand); text-align: center; padding: 20px; font-weight: 600; }
        .mt-sheet { position: relative; z-index: 2; background: #fff; border-radius: 24px 24px 0 0; margin-top: -24px; padding: 20px 18px 24px; box-shadow: 0 -8px 24px rgba(14, 42, 71, .12); display: grid; gap: 14px; }
        @media (min-width: 861px) { .mt-sheet { border-radius: 20px; margin-top: 12px; } }
        .mt-titre { font: 800 1.45rem/1.2 var(--display, inherit); margin: 0; color: var(--fg); }
        .mt-sous { margin: -8px 0 0; color: var(--muted); }
        .mt-suivi { padding: 4px 6px 0; }
        .mt-rail { position: relative; height: 8px; border-radius: 99px; background: #e6ebf2; }
        .mt-plein { position: absolute; inset: 0 auto 0 0; border-radius: 99px; background: var(--accent); transition: width 1s ease; }
        .mt-bus { position: absolute; top: 50%; transform: translate(-50%, -50%); width: 30px; height: 30px; border-radius: 50%; background: var(--accent); color: #fff; display: grid; place-items: center; border: 3px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,.25); transition: left 1s ease; }
        .mt-etapes { display: flex; justify-content: space-between; font-size: 13px; color: var(--muted); margin-top: 10px; }
        .mt-vehicule { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; border-radius: 16px; background: #f5f7fa; }
        .mt-vehicule img { width: 132px; height: 82px; object-fit: contain; flex: none; }
        .mt-vehicule-vide { justify-content: flex-start; color: var(--muted); }
        .mt-plaque { font-size: 18px !important; }
        .mt-plaque-vide { font: 600 13px var(--body) !important; letter-spacing: 0 !important; border-style: dashed !important; color: var(--muted); }
        .mt-chauffeur-ligne { display: flex; align-items: center; gap: 12px; }
        .mt-chauffeur-ligne div { flex: 1; display: grid; min-width: 0; }
        .mt-chauffeur-ligne small { color: var(--muted); font-size: 13px; }
        .mt-photo { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; flex: none; }
        .mt-initiale { display: grid; place-items: center; background: var(--brand); color: #fff; font: 700 18px var(--body); }
        .mt-appel-rond { width: 48px; height: 48px; border-radius: 50%; display: grid; place-items: center; background: #1a8f3c; color: #fff; flex: none; box-shadow: 0 3px 10px rgba(26,143,60,.35); }
        .mt-maj { margin: -10px 0 0; font-size: 13px; color: var(--muted); }
        .mt-maj button { border: 0; background: none; padding: 0; color: var(--brand); font: 600 13px var(--body); text-decoration: underline; cursor: pointer; }
        .mt-v-txt { display: grid; gap: 4px; min-width: 0; }
        .mt-v-nom { font-weight: 600; }
        .mt-pastille { display: inline-block; width: 12px; height: 12px; border-radius: 50%; border: 1px solid rgba(0,0,0,.2); vertical-align: -1px; }
        .mt-plaque { justify-self: start; font: 700 15px ui-monospace, monospace; letter-spacing: .08em; padding: 3px 10px; border: 2px solid #111; border-radius: 6px; background: #fff; }
        .mt-chauffeur { color: var(--muted); display: flex; align-items: center; gap: 5px; }
        .mt-arret { display: flex; gap: 10px; align-items: flex-start; color: var(--brand); }
        .mt-arret div { display: grid; color: var(--fg); min-width: 0; }
        .mt-arret small { color: var(--muted); }
        .mt-arret .mt-moi { color: #1a8f3c; font-weight: 600; }
        .mt-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .mt-actions .mt-btn:first-child { grid-column: 1 / -1; }
        .mt-btn { justify-content: center; }
        .mt-aide { border-top: 1px solid var(--line); padding-top: 10px; }
        .mt-aide summary { font-weight: 600; cursor: pointer; }
        .mt-aide ol { padding-left: 20px; display: grid; gap: 6px; }
        .mt-note { font-size: 13px; color: var(--muted); margin: 0; }
        .mt-vide { text-align: center; padding: 48px 20px; display: grid; justify-items: center; gap: 10px; }
        .mt-vide-ico { width: 72px; height: 72px; border-radius: 50%; display: grid; place-items: center; background: var(--brand-soft, #eef2f8); color: var(--brand); }
    </style>
</div>
