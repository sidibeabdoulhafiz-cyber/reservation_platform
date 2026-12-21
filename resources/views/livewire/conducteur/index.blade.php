@php
    $departs = $this->departs;
    $termine = fn ($d) => $d->arrive_at || ($d->retour_at ?? $d->depart_at->copy()->addHours($d->retour_apres_min ? 14 : 8))->isPast();
    $actifs = $departs->reject($termine)->values();
    $passes = $departs->filter($termine)->values();
    $prochain = $actifs->first();
    $suivants = $actifs->slice(1);
    $v = $this->vehicule;
    $etat = fn ($d) => $d->arrive_at ? ['Arrivé', 'ok'] : ($d->parti_at ? ['En route', 'route'] : ['À venir', 'avenir']);
@endphp
<div class="narrow ch">
    <header class="ch-tete">
        <div>
            <p class="kicker" style="margin:0">Espace chauffeur</p>
            <h1>Bonjour {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</h1>
        </div>
        <a href="{{ route('conducteur.profil') }}" class="ch-veh" aria-label="Mon véhicule">
            @if ($v)
                <span class="ch-pastille" style="background: {{ $v->couleurSure() }}"></span>
                <span class="mono">{{ $v->immatriculation ?: 'Plaque ?' }}</span>
            @else
                <x-ico name="bus" size="16" /> Ajouter mon véhicule
            @endif
        </a>
    </header>

    @if (! $prochain)
        <section class="ch-vide">
            <span><x-ico name="route" size="32" /></span>
            <h2>Aucun trajet prévu</h2>
            <p>Vos trajets apparaîtront ici dès que CotaTrans vous en attribue un.</p>
            @unless ($v)
                <a class="btn" href="{{ route('conducteur.profil') }}">Renseigner mon véhicule</a>
            @endunless
        </section>
    @else
        @php [$lib, $cls] = $etat($prochain); $nbPax = (int) $prochain->passagers_payes; @endphp
        <a href="{{ route('conducteur.trajet', $prochain) }}" class="ch-prochain">
            <div class="ch-p-haut">
                <span class="ch-etat {{ $cls }}">{{ $lib }}</span>
                <span class="ch-quand">{{ $prochain->depart_at->isToday() ? 'Aujourd’hui' : ($prochain->depart_at->isTomorrow() ? 'Demain' : ucfirst($prochain->depart_at->locale('fr')->translatedFormat('l j F'))) }}</span>
            </div>
            <p class="ch-heure">{{ $prochain->depart_at->format('H\hi') }}</p>
            <p class="ch-nom">Départ {{ $prochain->nom }}</p>
            <p class="ch-evt">→ {{ $prochain->evenement?->lieu }} · {{ $prochain->evenement?->titre }}</p>
            <div class="ch-chiffres">
                <span><b>{{ $nbPax }}</b> / {{ $prochain->places_total }} passagers</span>
                <span><b>{{ $prochain->tarifs->count() }}</b> arrêt{{ $prochain->tarifs->count() > 1 ? 's' : '' }}</span>
            </div>
            <span class="btn ch-ouvrir">{{ $prochain->parti_at ? 'Continuer le trajet' : 'Ouvrir le trajet' }} <x-ico name="arrow-right" size="18" /></span>
        </a>

        @if ($suivants->isNotEmpty())
            <h2 class="ch-titre">Ensuite</h2>
            <div class="ch-liste">
                @foreach ($suivants as $d)
                    @php [$lib, $cls] = $etat($d); @endphp
                    <a href="{{ route('conducteur.trajet', $d) }}" class="ch-ligne" wire:key="d-{{ $d->id }}">
                        <span class="ch-date"><b>{{ $d->depart_at->format('d') }}</b><small>{{ $d->depart_at->locale('fr')->translatedFormat('M') }}</small></span>
                        <span class="ch-l-txt"><b>{{ $d->depart_at->format('H\hi') }} · Départ {{ $d->nom }}</b><small>{{ $d->evenement?->titre }} · {{ (int) $d->passagers_payes }}/{{ $d->places_total }} passagers</small></span>
                        <x-ico name="arrow-right" size="16" />
                    </a>
                @endforeach
            </div>
        @endif
    @endif

    @if ($passes->isNotEmpty())
        <details class="ch-passes">
            <summary>Trajets terminés ({{ $passes->count() }})</summary>
            @foreach ($passes as $d)
                <a href="{{ route('conducteur.trajet', $d) }}" class="ch-ligne ch-fini">
                    <span class="ch-l-txt"><b>{{ $d->depart_at->format('d/m H\hi') }} · Départ {{ $d->nom }}</b><small>{{ $d->evenement?->titre }}</small></span>
                </a>
            @endforeach
        </details>
    @endif

    <style>
        .ch { padding-bottom: 20px; }
        .ch-tete { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; margin: 18px 0 16px; }
        .ch-tete h1 { margin: 2px 0 0; font-size: 1.6rem; }
        .ch-veh { display: inline-flex; align-items: center; gap: 7px; padding: 8px 12px; border-radius: 99px; border: 1px solid var(--line); background: #fff; text-decoration: none; color: var(--fg); font-size: 14px; white-space: nowrap; }
        .ch-veh .mono { font: 700 13px ui-monospace, monospace; letter-spacing: .05em; }
        .ch-pastille { width: 12px; height: 12px; border-radius: 50%; border: 1px solid rgba(0,0,0,.2); }
        .ch-prochain { display: grid; gap: 4px; padding: 18px; border-radius: 22px; background: var(--brand); color: #fff; text-decoration: none; box-shadow: 0 10px 28px rgba(14,42,71,.25); }
        .ch-p-haut { display: flex; justify-content: space-between; align-items: center; }
        .ch-etat { font: 700 12px var(--body); padding: 4px 10px; border-radius: 99px; background: rgba(255,255,255,.16); }
        .ch-etat.route { background: var(--accent); }
        .ch-etat.ok { background: #1a8f3c; }
        .ch-quand { font-size: 14px; opacity: .85; }
        .ch-heure { font: 800 2.6rem/1 var(--display, inherit); margin: 10px 0 0; }
        .ch-nom { font: 700 1.2rem var(--body); margin: 0; }
        .ch-evt { margin: 0; opacity: .85; font-size: 14.5px; }
        .ch-chiffres { display: flex; gap: 16px; margin: 10px 0 6px; font-size: 14px; opacity: .95; }
        .ch-chiffres b { font-size: 1.1rem; }
        .ch-ouvrir { justify-content: center; background: #fff; color: var(--brand); margin-top: 6px; }
        .ch-titre { font-size: 1rem; margin: 22px 0 8px; color: var(--muted); text-transform: uppercase; letter-spacing: .06em; }
        .ch-liste { display: grid; gap: 8px; }
        .ch-ligne { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 16px; background: #fff; border: 1px solid var(--line); text-decoration: none; color: var(--fg); }
        .ch-date { width: 46px; flex: none; display: grid; text-align: center; border-radius: 12px; background: var(--brand-soft, #eef2f8); color: var(--brand); padding: 5px 0; }
        .ch-date b { font-size: 1.15rem; line-height: 1.1; }
        .ch-date small { font-size: 11px; text-transform: uppercase; }
        .ch-l-txt { flex: 1; display: grid; min-width: 0; }
        .ch-l-txt small { color: var(--muted); }
        .ch-passes { margin-top: 20px; }
        .ch-passes summary { font-weight: 600; color: var(--muted); cursor: pointer; margin-bottom: 8px; }
        .ch-fini { opacity: .7; margin-bottom: 6px; }
        .ch-vide { text-align: center; padding: 40px 16px; display: grid; justify-items: center; gap: 8px; }
        .ch-vide > span { width: 68px; height: 68px; border-radius: 50%; display: grid; place-items: center; background: var(--brand-soft, #eef2f8); color: var(--brand); }
    </style>
</div>
