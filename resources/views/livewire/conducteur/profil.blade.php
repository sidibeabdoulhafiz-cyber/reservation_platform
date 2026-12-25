<div class="narrow cprofil">
    <a href="{{ route('conducteur.index') }}" class="back"><x-ico name="arrow-left" size="18" /> Mes trajets</a>
    <header class="page-head">
        <div>
            <p class="kicker" style="margin:0 0 4px">Espace chauffeur</p>
            <h1>Mon profil et mon véhicule</h1>
            <p style="margin:4px 0 0;color:var(--muted)">Les passagers de vos trajets voient ces informations pour vous reconnaître{{ $nbTrajets ? ' ('.$nbTrajets.' trajet'.($nbTrajets > 1 ? 's' : '').' à venir)' : '' }}.</p>
        </div>
    </header>

    {{-- Aperçu : ce que voit le passager --}}
    <div class="cp-apercu" wire:ignore.self>
        <img data-vehicule-img data-couleur="{{ $vCouleur }}" wire:key="apercu-{{ $vCouleur }}" alt="Aperçu du véhicule" width="132" height="82">
        <div>
            <b>{{ $vNom ?: 'Mon véhicule' }}</b>
            <span><span class="cp-pastille" style="background: {{ $vCouleur }}"></span> {{ $couleurs[strtoupper($vCouleur)] ?? 'Couleur personnalisée' }}{{ $vMarque ? ' · '.$vMarque : '' }}</span>
            @if ($vPlaque)<span class="cp-plaque">{{ $vPlaque }}</span>@endif
            <small>Chauffeur : {{ $nom }}</small>
        </div>
    </div>

    @if ($enregistre)
        <div class="alert alert-ok" role="status" wire:transition><x-ico name="check-circle" /> Enregistré. Les passagers voient déjà ces informations.</div>
    @endif

    <form wire:submit="enregistrer" class="panel cp-form" novalidate x-on:input="$wire.enregistre = false">
        <h2>Moi</h2>
        <div class="cp-moi">
            <label class="cp-photo">
                @if ($photo && method_exists($photo, 'temporaryUrl'))
                    <img src="{{ $photo->temporaryUrl() }}" alt="">
                @elseif ($photoUrl)
                    <img src="{{ $photoUrl }}" alt="">
                @else
                    <span><x-ico name="user" size="30" /></span>
                @endif
                <small>Photo</small>
                <input type="file" accept="image/jpeg,image/png,image/webp" wire:model="photo" class="sr-only">
            </label>
            <div class="cp-moi-champs">
                <label class="field">Nom complet *
                    <input type="text" wire:model.blur="nom" autocomplete="name">
                    @error('nom') <span class="err">{{ $message }}</span> @enderror
                </label>
                <label class="field">Téléphone *
                    <input type="tel" wire:model.blur="tel" autocomplete="tel" inputmode="tel" placeholder="07 00 00 00 00">
                    @error('tel') <span class="err">{{ $message }}</span> @enderror
                </label>
            </div>
        </div>
        @error('photo') <p class="err">{{ $message }}</p> @enderror
        <p class="hint">Photo et numéro aident les passagers à vous trouver. Le numéro n’apparaît que s’il n’y a pas de contrôleur sur le trajet.</p>

        <h2>Mon véhicule</h2>
        <label class="field">Nom du véhicule *
            <input type="text" wire:model.live.debounce.400ms="vNom" placeholder="ex. Sprinter 1">
            @error('vNom') <span class="err">{{ $message }}</span> @enderror
        </label>
        <label class="field">Marque et modèle
            <input type="text" wire:model.live.debounce.400ms="vMarque" placeholder="ex. Mercedes Sprinter, Toyota Coaster">
        </label>

        <fieldset class="field">
            <legend>Couleur *</legend>
            <div class="cp-couleurs" role="radiogroup" aria-label="Couleur du véhicule">
                @foreach ($couleurs as $hex => $libelle)
                    <button type="button" role="radio" aria-checked="{{ strtoupper($vCouleur) === $hex ? 'true' : 'false' }}" title="{{ $libelle }}"
                            wire:click="choisirCouleur('{{ $hex }}')" @class(['cp-c', 'on' => strtoupper($vCouleur) === $hex])>
                        <span style="background: {{ $hex }}"></span><small>{{ $libelle }}</small>
                    </button>
                @endforeach
                <label class="cp-c cp-autre" title="Autre couleur">
                    <input type="color" wire:model.live="vCouleur"><small>Autre</small>
                </label>
            </div>
            @error('vCouleur') <span class="err">{{ $message }}</span> @enderror
        </fieldset>

        <div class="cp-2">
            <label class="field">Immatriculation *
                <input type="text" wire:model.live.debounce.400ms="vPlaque" placeholder="ex. 1234 AB 01" autocapitalize="characters" style="text-transform:uppercase">
                @error('vPlaque') <span class="err">{{ $message }}</span> @enderror
            </label>
            <label class="field">Places assises *
                <input type="number" wire:model.blur="vPlaces" min="1" max="80" inputmode="numeric">
                @error('vPlaces') <span class="err">{{ $message }}</span> @enderror
            </label>
        </div>
        <label class="field">Confort (facultatif)
            <textarea wire:model.blur="vDescription" rows="2" maxlength="300" placeholder="ex. Climatisé, sièges inclinables, prise USB"></textarea>
        </label>
        <p class="hint">Le nombre de places vendues sur chaque trajet reste fixé par CotaTrans.</p>

        <div class="cp-actions">
            <button type="submit" class="btn btn-lg" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="enregistrer">Enregistrer</span>
                <span wire:loading wire:target="enregistrer">Enregistrement…</span>
            </button>
        </div>
    </form>

    @once
        <script type="importmap">{"imports":{"three":"{{ asset('vendor/three/three.module.min.js') }}"}}</script>
        <script type="module" src="{{ asset('js/vehicule-3d.js') }}?v={{ @filemtime(public_path('js/vehicule-3d.js')) }}"></script>
    @endonce
    <style>
        .cp-apercu { display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 18px; background: #f5f7fa; border: 1px solid var(--line); margin-bottom: 14px; }
        .cp-apercu img { width: 132px; height: 82px; object-fit: contain; flex: none; }
        .cp-apercu div { display: grid; gap: 3px; min-width: 0; }
        .cp-apercu small { color: var(--muted); }
        .cp-pastille { display: inline-block; width: 12px; height: 12px; border-radius: 50%; border: 1px solid rgba(0,0,0,.2); vertical-align: -1px; }
        .cp-plaque { justify-self: start; font: 700 14px ui-monospace, monospace; letter-spacing: .08em; padding: 2px 9px; border: 2px solid #111; border-radius: 6px; background: #fff; }
        .cp-form h2 { font-size: 1.1rem; margin: 6px 0 12px; }
        .cp-form h2 + * { margin-top: 0; }
        .cp-moi { display: flex; gap: 14px; align-items: flex-start; }
        .cp-moi-champs { flex: 1; min-width: 0; }
        .cp-photo { position: relative; flex: none; width: 84px; display: grid; justify-items: center; gap: 4px; cursor: pointer; color: var(--muted); }
        .cp-photo img, .cp-photo span { width: 84px; height: 84px; border-radius: 50%; object-fit: cover; background: #eef2f8; display: grid; place-items: center; border: 2px dashed var(--line); }
        .cp-couleurs { display: grid; grid-template-columns: repeat(auto-fill, minmax(64px, 1fr)); gap: 8px; }
        .cp-c { display: grid; justify-items: center; gap: 4px; padding: 8px 4px; border: 1.5px solid var(--line); border-radius: 12px; background: #fff; cursor: pointer; font: inherit; }
        .cp-c span { width: 30px; height: 30px; border-radius: 50%; border: 1px solid rgba(0,0,0,.18); }
        .cp-c input[type=color] { -webkit-appearance: none; appearance: none; width: 30px; min-width: 30px; height: 30px; flex: none; aspect-ratio: 1; border-radius: 50%; border: 1px solid rgba(0,0,0,.18); padding: 0; background: conic-gradient(red, yellow, lime, cyan, blue, magenta, red); cursor: pointer; overflow: hidden; }
        .cp-c input[type=color]::-webkit-color-swatch-wrapper { padding: 0; }
        .cp-c input[type=color]::-webkit-color-swatch { border: 0; border-radius: 50%; opacity: 0; }
        .cp-c input[type=color]::-moz-color-swatch { border: 0; opacity: 0; }
        .cp-c small { font-size: 12px; color: var(--fg); }
        .cp-c.on { border-color: var(--brand); box-shadow: inset 0 0 0 1px var(--brand); background: var(--brand-soft, #eef2f8); }
        .cp-2 { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 12px; }
        .cp-actions { position: sticky; bottom: calc(70px + env(safe-area-inset-bottom)); padding: 10px 0 0; background: linear-gradient(to top, #fff 75%, rgba(255,255,255,0)); }
        .cp-actions .btn { width: 100%; justify-content: center; }
        @media (min-width: 861px) { .cp-actions { bottom: 0; } }
    </style>
</div>
