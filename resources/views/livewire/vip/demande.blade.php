<div class="vip-page">
    @php
        $evt = $this->evenement;
        $cat = $this->categorie;
        $prix = $this->prix;
    @endphp

    <a href="{{ $evt ? $evt->urlPublique() : route('home') }}" class="back noprint"><x-ico name="arrow-left" size="18" /> {{ $evt ? 'Retour à l’événement' : 'Accueil' }}</a>

    <header class="vip-hero">
        <span class="vip-badge"><x-ico name="crown" size="15" /> Transport privé</span>
        <h1>Un véhicule rien que pour vous</h1>
        <p class="lead">Pour votre famille, vos amis ou votre équipe : votre chauffeur vous prend où vous voulez{{ $evt ? ' et vous dépose à '.$evt->lieu : '' }}. Personne d’autre à bord.</p>
        @if ($evt)
            <p class="vip-evt"><x-ico name="calendar" size="16" /> {{ $evt->titre }} · {{ $evt->debut_at->locale('fr')->translatedFormat('l j F · H\hi') }}</p>
        @endif
    </header>

    @error('vip') <div class="alert alert-err" role="alert"><x-ico name="alert" /> {{ $message }}</div> @enderror

    <form wire:submit="envoyer" class="vip-grid" novalidate>
        <div class="vip-main">
            <fieldset class="panel">
                <legend><span class="num">1</span> Votre véhicule</legend>
                <div class="vip-cats" role="radiogroup" aria-label="Type de véhicule">
                    @foreach ($this->categories as $c)
                        @php $on = (int) $categorie_vip_id === $c->id; $tropPetit = $c->places_max < $nb_personnes; @endphp
                        <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:key="cat-{{ $c->id }}"
                                wire:click="choisirCategorie({{ $c->id }})" @class(['vip-cat', 'on' => $on, 'petit' => $tropPetit])>
                            @if ($c->imageUrl())
                                <img src="{{ $c->imageUrl() }}" alt="" loading="lazy">
                            @else
                                <span class="vip-cat-ico" aria-hidden="true"><x-ico name="car" size="30" /></span>
                            @endif
                            <b>{{ $c->nom }}</b>
                            <small><x-ico name="users" size="14" /> {{ $c->places_max }} place{{ $c->places_max > 1 ? 's' : '' }}</small>
                            <small class="vip-cat-prix">{{ $c->prixDes() ? 'dès '.number_format($c->prixDes(), 0, ',', ' ').' F' : 'Sur devis' }}</small>
                        </button>
                    @endforeach
                </div>
                @if ($cat?->description)
                    <p class="hint" style="margin:12px 0 0">{{ $cat->description }}</p>
                @endif
                @error('categorie_vip_id') <span class="err">{{ $message }}</span> @enderror
            </fieldset>

            <fieldset class="panel">
                <legend><span class="num">2</span> Votre trajet</legend>
                <div class="grid2">
                    <label class="field">Commune de départ
                        <input type="text" wire:model.live.debounce.400ms="commune_depart" list="vip-communes" placeholder="Ex. Cocody" autocomplete="address-level2">
                        <datalist id="vip-communes">@foreach ($this->communes as $c)<option value="{{ $c }}">@endforeach</datalist>
                        @error('commune_depart') <span class="err">{{ $message }}</span> @enderror
                    </label>
                    <label class="field">Adresse ou repère (facultatif)
                        <input type="text" wire:model.blur="adresse_depart" placeholder="Ex. Riviera 3, près de la pharmacie" maxlength="200">
                    </label>
                    <label class="field" style="grid-column:1/-1">Destination
                        <input type="text" wire:model.blur="destination" placeholder="Lieu de l’événement" maxlength="200">
                        @error('destination') <span class="err">{{ $message }}</span> @enderror
                    </label>
                    <label class="field">Date du départ
                        <input type="date" wire:model.blur="jour" min="{{ now()->format('Y-m-d') }}">
                        @error('jour') <span class="err">{{ $message }}</span> @enderror
                        @error('depart_at') <span class="err">{{ $message }}</span> @enderror
                    </label>
                    <label class="field">Heure de prise en charge
                        <input type="time" wire:model.blur="heure">
                        @error('heure') <span class="err">{{ $message }}</span> @enderror
                    </label>
                </div>

                <div class="vip-seg" role="group" aria-label="Formule du trajet">
                    <button type="button" @class(['on' => $aller_retour]) aria-pressed="{{ $aller_retour ? 'true' : 'false' }}" wire:click="$set('aller_retour', true)">
                        <x-ico name="repeat" size="20" />
                        <span><b>Aller-retour</b><small>On vous ramène après</small></span>
                    </button>
                    <button type="button" @class(['on' => ! $aller_retour]) aria-pressed="{{ ! $aller_retour ? 'true' : 'false' }}" wire:click="$set('aller_retour', false)">
                        <x-ico name="arrow-right" size="20" />
                        <span><b>Aller simple</b><small>Juste le trajet aller</small></span>
                    </button>
                </div>
                @if ($aller_retour)
                    <div class="grid2">
                        <label class="field">Date du retour
                            <input type="date" wire:model.blur="retour_jour">
                            @error('retour_jour') <span class="err">{{ $message }}</span> @enderror
                            @error('retour_at') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Heure du retour
                            <input type="time" wire:model.blur="retour_heure">
                            @error('retour_heure') <span class="err">{{ $message }}</span> @enderror
                        </label>
                    </div>
                @endif
                @if ($cat?->tarif_heure)
                    <label class="field">Mise à disposition (facultatif)
                        <select wire:model.live="heures_dispo">
                            <option value="">Non, seulement le trajet</option>
                            @foreach ([2, 3, 4, 6, 8, 10, 12] as $h)
                                <option value="{{ $h }}">{{ $h }} heures (+{{ number_format($h * $cat->tarif_heure, 0, ',', ' ') }} F)</option>
                            @endforeach
                        </select>
                        <span class="hint" style="margin:4px 0 0">Le chauffeur reste avec vous sur place.</span>
                    </label>
                @endif
            </fieldset>

            <fieldset class="panel">
                <legend><span class="num">3</span> Vous et vos proches</legend>
                <div class="qty-row">
                    <div class="stepper">
                        <button type="button" wire:click="$set('nb_personnes', {{ max(1, $nb_personnes - 1) }})" aria-label="Une personne de moins" @disabled($nb_personnes <= 1)><x-ico name="minus" /></button>
                        <output aria-live="polite">{{ $nb_personnes }}</output>
                        <button type="button" wire:click="$set('nb_personnes', {{ min(60, $nb_personnes + 1) }})" aria-label="Une personne de plus"><x-ico name="plus" /></button>
                    </div>
                    <span class="hint" style="margin:0">personne{{ $nb_personnes > 1 ? 's' : '' }}, enfants compris</span>
                </div>
                @if ($cat && $nb_personnes > $cat->places_max)
                    <p class="err">Le véhicule « {{ $cat->nom }} » accueille {{ $cat->places_max }} personnes au maximum : choisissez un véhicule plus grand.</p>
                @endif
                @error('nb_personnes') <span class="err">{{ $message }}</span> @enderror
                <label class="field">Besoins particuliers (facultatif)
                    <textarea wire:model.blur="besoins" rows="3" maxlength="1000" placeholder="Siège enfant, poussette, bagages, arrêt en route…"></textarea>
                </label>
                <div class="grid2">
                    <label class="field">Nom complet
                        <input type="text" wire:model.blur="contact_nom" autocomplete="name">
                        @error('contact_nom') <span class="err">{{ $message }}</span> @enderror
                    </label>
                    <label class="field">Téléphone (WhatsApp)
                        <input type="tel" wire:model.blur="contact_tel" inputmode="tel" autocomplete="tel" placeholder="07 00 00 00 00">
                        @error('contact_tel') <span class="err">{{ $message }}</span> @enderror
                    </label>
                    <label class="field" style="grid-column:1/-1">E-mail
                        <input type="email" wire:model.blur="contact_email" autocomplete="email">
                        @error('contact_email') <span class="err">{{ $message }}</span> @enderror
                    </label>
                </div>
            </fieldset>
        </div>

        <aside class="vip-side">
            <div class="panel vip-recap">
                <h3>Votre transport privé</h3>
                <ul class="vip-lignes">
                    <li><span>Véhicule</span><b>{{ $cat?->nom ?? '—' }}</b></li>
                    <li><span>Trajet</span><b>{{ $commune_depart ?: '…' }} → {{ \Illuminate\Support\Str::limit($destination ?: '…', 40) }}</b></li>
                    <li><span>Formule</span><b>{{ $aller_retour ? 'Aller-retour' : 'Aller simple' }}{{ $heures_dispo !== '' ? ' + '.$heures_dispo.' h' : '' }}</b></li>
                    <li><span>Personnes</span><b>{{ $nb_personnes }}</b></li>
                </ul>
                <div class="vip-prix" aria-live="polite">
                    @if ($prix)
                        <span>Tarif</span><strong>{{ number_format($prix, 0, ',', ' ') }} FCFA</strong>
                        <small>Pour le véhicule entier, chauffeur et carburant compris.</small>
                    @elseif ($cat && $commune_depart !== '')
                        <span>Tarif</span><strong>Sur devis</strong>
                        <small>Nous vous envoyons un prix précis rapidement.</small>
                    @else
                        <span>Tarif</span><strong>—</strong>
                        <small>Indiquez votre commune de départ.</small>
                    @endif
                </div>
                @if ($cat?->conditions || \App\Support\TransportVip::conditions())
                    <details class="vip-cond"><summary>Conditions</summary><p>{!! nl2br(e(trim($cat?->conditions."\n".\App\Support\TransportVip::conditions()))) !!}</p></details>
                @endif
                <button class="cta" type="submit" wire:loading.attr="disabled" wire:target="envoyer" @disabled($cat && $nb_personnes > $cat->places_max)>
                    <span wire:loading.remove wire:target="envoyer">{{ auth()->check() ? 'Envoyer ma demande' : 'Créer mon compte et envoyer' }}</span>
                    <span wire:loading wire:target="envoyer">Un instant…</span>
                </button>
                <p class="hint" style="margin:10px 0 0;text-align:center">
                    @if ($prix && ! \App\Support\TransportVip::validationRequise())
                        Vous payez juste après, si un véhicule est libre.
                    @else
                        Sans engagement : vous payez seulement après notre confirmation.
                    @endif
                </p>
            </div>
            <a class="vip-collectif" href="{{ $evt ? $evt->urlPublique() : route('home') }}">
                <x-ico name="bus" size="18" /> <span>Vous préférez le car partagé ? <b>Moins cher, ramassage près de chez vous.</b></span>
            </a>
        </aside>
    </form>

    <style>
        .vip-page .back { display: inline-block; color: var(--muted); text-decoration: none; font-weight: 600; font-size: 14px; margin-bottom: 14px; }
        .vip-hero { background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 100%); color: #fff; border-radius: var(--r-lg); padding: 26px 22px; margin-bottom: 20px; box-shadow: var(--shadow); }
        .vip-hero h1 { color: #fff; margin: 10px 0 6px; }
        .vip-hero .lead { color: rgba(255,255,255,.82); margin: 0; max-width: 60ch; }
        .vip-badge { display: inline-flex; align-items: center; gap: 6px; background: linear-gradient(90deg, var(--accent), #ffb37a); color: #fff; font: 700 12.5px var(--body); text-transform: uppercase; letter-spacing: .06em; border-radius: 99px; padding: 5px 11px; }
        .vip-evt { display: inline-flex; gap: 8px; align-items: center; margin: 12px 0 0; background: rgba(255,255,255,.1); border-radius: 99px; padding: 6px 12px; font-size: 14px; }
        .vip-grid { display: grid; gap: 18px; grid-template-columns: minmax(0, 1fr); align-items: start; }
        @media (min-width: 960px) { .vip-grid { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); } .vip-side { position: sticky; top: 92px; } }
        .vip-main { display: grid; gap: 16px; min-width: 0; }
        .vip-main fieldset { margin: 0; }
        .vip-cats { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; }
        .vip-cat { display: grid; justify-items: start; gap: 2px; text-align: left; border: 1.5px solid var(--line); background: #fff; border-radius: 14px; padding: 10px; cursor: pointer; font: inherit; color: var(--fg); min-height: 44px; }
        .vip-cat img { width: 100%; aspect-ratio: 16/10; object-fit: cover; border-radius: 10px; margin-bottom: 6px; }
        .vip-cat-ico { width: 100%; aspect-ratio: 16/10; display: grid; place-items: center; background: var(--soft); border-radius: 10px; color: var(--brand); margin-bottom: 6px; }
        .vip-cat small { color: var(--muted); font-size: 13px; display: inline-flex; gap: 4px; align-items: center; }
        .vip-cat .vip-cat-prix { color: var(--fg); font-weight: 600; }
        .vip-cat.on { border-color: var(--accent-dark); box-shadow: 0 0 0 3px rgba(212,162,76,.25); }
        .vip-cat.petit { opacity: .55; }
        .vip-seg { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; margin: 6px 0 14px; padding: 5px; background: var(--brand-soft); border-radius: 16px; }
        .vip-seg button { display: flex; align-items: center; gap: 10px; min-height: 56px; padding: 8px 12px; border: 2px solid transparent; border-radius: 12px; background: transparent; color: var(--brand); font: inherit; text-align: left; cursor: pointer; transition: background .15s ease, color .15s ease, box-shadow .15s ease; }
        .vip-seg button span { display: grid; min-width: 0; line-height: 1.2; }
        .vip-seg button b { font-size: 15px; }
        .vip-seg button small { font-size: 12.5px; color: var(--muted); }
        .vip-seg button .ico { flex: none; }
        .vip-seg button:hover { background: rgba(255,255,255,.7); }
        .vip-seg button.on { background: var(--brand); color: #fff; box-shadow: 0 6px 14px rgba(12,65,115,.25); }
        .vip-seg button.on small { color: rgba(255,255,255,.8); }
        .vip-seg button.on .ico { color: var(--accent); }
        .vip-seg button:focus-visible { outline: none; border-color: var(--accent); }
        @media (max-width: 420px) { .vip-seg button small { display: none; } .vip-seg button { min-height: 50px; gap: 8px; } }
        @media (prefers-reduced-motion: reduce) { .vip-seg button { transition: none; } }
        .vip-page .qty-row { display: flex; align-items: center; gap: 14px; margin-bottom: 14px; }
        .vip-recap h3 { margin: 0 0 12px; color: var(--brand); }
        .vip-lignes { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
        .vip-lignes li { display: flex; justify-content: space-between; gap: 12px; font-size: 14.5px; }
        .vip-lignes span { color: var(--muted); }
        .vip-lignes b { text-align: right; }
        .vip-prix { margin: 14px 0; padding: 14px; border-radius: 12px; background: linear-gradient(135deg, var(--accent-soft), #fff); border: 1px solid #fcd3b5; display: grid; gap: 2px; }
        .vip-prix span { color: var(--muted); font-size: 13px; text-transform: uppercase; letter-spacing: .05em; }
        .vip-prix strong { font-size: 1.5rem; color: var(--fg); }
        .vip-prix small { color: var(--muted); }
        .vip-cond { margin-bottom: 12px; font-size: 14px; }
        .vip-cond summary { cursor: pointer; font-weight: 600; color: var(--brand); }
        .vip-collectif { display: flex; gap: 10px; align-items: center; margin-top: 12px; padding: 12px 14px; border-radius: 12px; border: 1px dashed var(--line); color: var(--muted); text-decoration: none; font-size: 14px; }
        .vip-collectif b { color: var(--fg); font-weight: 600; }
    </style>
</div>
