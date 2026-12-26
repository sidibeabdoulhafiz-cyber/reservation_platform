<div class="narrow mp" @if ($this->depart) wire:poll.20s.visible @endif x-data="{ q: '', net(t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '') } }">
    @php
        $d = $this->depart;
        $tous = $this->parArret->flatten(1);
        $aBord = $tous->filter(fn ($b) => $b->aller_scanne_at)->count();
    @endphp
    <header class="page-head">
        <div>
            <p class="kicker" style="margin:0 0 4px">Agent de bord</p>
            <h1>Mes passagers</h1>
        </div>
    </header>

    <x-activer-push titre="Soyez prévenu à chaque message" texte="Vos clients vous écrivent : recevez leurs messages même quand CotaTrans est fermé." />

    @if (! $d)
        <section class="panel">
            <h2 style="font-size:1.15rem;margin-top:0">Aucun véhicule ne vous est confié</h2>
            <p style="margin-bottom:0">Dès que l’équipe CotaTrans vous choisit comme contrôleur d’un départ, la liste de ses clients s’affiche ici.</p>
        </section>
    @else
        @if ($this->departs->count() > 1)
            <label class="field" style="margin-bottom:14px">Véhicule
                <select wire:model.live="departId">
                    @foreach ($this->departs as $x)
                        <option value="{{ $x->id }}" @selected($x->is($d))>{{ $x->nom }} · {{ $x->evenement?->titre }} · {{ $x->depart_at->format('d/m H\hi') }}{{ $x->vehicule ? ' · '.$x->vehicule->nom : '' }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        <section class="mp-tete">
            <h2>{{ $d->nom }}</h2>
            <p>{{ $d->evenement?->titre }} · {{ $d->depart_at->locale('fr')->translatedFormat('l j F à H\hi') }}</p>
            <p>{{ $d->vehicule?->nom ?? 'Véhicule à préciser' }}{{ $d->vehicule?->immatriculation ? ' · '.$d->vehicule->immatriculation : '' }}{{ $d->conducteur ? ' · Chauffeur : '.$d->conducteur->name : '' }}</p>
            @if ($d->retourTexte()) <p>Retour : {{ $d->retourTexte() }}</p> @endif
            <div class="mp-nb"><span><b>{{ $tous->count() }}</b> attendu{{ $tous->count() > 1 ? 's' : '' }}</span><span><b>{{ $aBord }}</b> à bord</span><span><b>{{ $tous->count() - $aBord }}</b> manquant{{ $tous->count() - $aBord > 1 ? 's' : '' }}</span></div>
        </section>

        <div class="mp-actions noprint">
            <a class="btn" href="{{ route('controle.scanner', ['depart' => $d->id]) }}"><x-ico name="scan" size="18" /> Scanner les billets</a>
            @if (\App\Support\Discussion::active())<a class="btn btn-ghost" href="{{ route('controle.discussions', ['depart' => $d->id]) }}"><x-ico name="chat" size="18" /> Discussions</a>@endif
            <a class="btn btn-ghost" href="{{ route('departs.liste', $d) }}" target="_blank">Imprimer</a>
        </div>

        @php $arrets = $d->tarifs->filter(fn ($t) => $t->actif || $this->parArret->has($t->zone_id)); @endphp
        @if ($arrets->isNotEmpty())
            <section class="panel mp-route" aria-label="Points de ramassage">
                <h3>Points de ramassage</h3>
                <ol>
                    @foreach ($arrets as $t)
                        @php $ici = $this->parArret->get($t->zone_id, collect()); $montes = $ici->filter(fn ($b) => $b->aller_scanne_at)->count(); @endphp
                        <li wire:key="route-{{ $t->id }}">
                            <time>{{ $t->heure() ?? '—' }}</time>
                            <span class="mp-nom"><b>{{ $t->zone?->nom }}</b><small>{{ $t->point_rdv ?: 'Point de rendez-vous à préciser' }}</small>
                                <small>{{ $ici->isEmpty() ? 'Aucun client' : $ici->count().' client'.($ici->count() > 1 ? 's' : '').' · '.$montes.' à bord' }}</small></span>
                            @if ($t->lat !== null && $t->lng !== null)<a class="mp-tel" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ $t->lat }},{{ $t->lng }}" target="_blank" rel="noopener" aria-label="Itinéraire vers {{ $t->zone?->nom }}"><x-ico name="navigation" size="18" /></a>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($this->changements->isNotEmpty())
            <section class="panel mp-chg" aria-label="Changements de ramassage">
                <h3>Changements de ramassage</h3>
                <ul>
                    @foreach ($this->changements as $c)
                        @php $attend = $c->statut === \App\Models\ChangementArret::DEMANDE; @endphp
                        <li wire:key="chg-{{ $c->id }}">
                            <span class="mp-nom"><b>{{ $c->reservation->user?->name ?? 'Client' }}@if ($c->reservation->quantite > 1) ({{ $c->reservation->quantite }} places)@endif</b>
                                <small>Avant : {{ $c->avant() }}</small><small class="mp-apres">{{ $attend ? 'Demande' : 'Maintenant' }} : {{ $c->apres() }}</small></span>
                            <span class="badge {{ $attend ? 'a_payer' : 'payee' }}">{{ $attend ? 'En attente' : 'Validé' }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($tous->isEmpty())
            <section class="panel"><p style="margin:0">Aucun client pour le moment. La liste se remplit à chaque réservation.</p></section>
        @else
            <label class="field" style="margin:0 0 12px">Chercher un client
                <input type="search" x-model="q" placeholder="Nom ou référence" autocomplete="off">
            </label>
            @foreach ($this->parArret as $zone => $billets)
                @php $arret = $d->tarifs->firstWhere('zone_id', $zone); @endphp
                <section class="panel mp-arret" wire:key="arret-{{ $d->id }}-{{ $zone }}">
                    <h3>{{ $arret?->heure() ?? $d->depart_at->format('H\hi') }} · {{ $billets->first()->reservation->zone?->nom }} <small>({{ $billets->count() }})</small></h3>
                    @if ($arret?->point_rdv)<p class="muted">{{ $arret->point_rdv }}</p>@endif
                    <ul>
                        @foreach ($billets as $b)
                            @php $r = $b->reservation; $tel = preg_replace('/[^\d+]/', '', (string) ($b->tel_passager ?: $r->user?->tel)); @endphp
                            <li wire:key="b-{{ $b->id }}" x-show="net(@js($b->nom_passager.' '.$r->user?->name.' '.$r->ref)).includes(net(q))">
                                <span class="mp-nom"><b>{{ $b->nom_passager ?: 'Passager' }}</b><small>@if ($b->siege)Siège {{ $b->siege }} · @endif<span class="mono">{{ $r->ref }}</span>@if ($r->quantite > 1) · groupe de {{ $r->quantite }}@endif</small></span>
                                <span class="badge {{ $b->aller_scanne_at ? 'payee' : 'a_payer' }}">{{ $b->aller_scanne_at ? 'À bord' : ($r->aEncaisser() ? 'À encaisser' : 'Attendu') }}</span>
                                @if ($r->user_id && \App\Support\Discussion::active())<a class="mp-tel" href="{{ route('controle.discussion', [$d, $r->user_id]) }}" aria-label="Écrire à {{ $r->user?->name }}"><x-ico name="chat" size="18" /></a>@endif
                                @if ($tel)<a class="mp-tel" href="tel:{{ $tel }}" aria-label="Appeler {{ $b->tel_passager ? $b->nom_passager : $r->user?->name.', qui a réservé' }}" title="{{ $b->tel_passager ?: $r->user?->tel }}"><x-ico name="phone" size="18" /></a>@endif
                                @if ($ou = $d->ramassage((int) $r->zone_id, $r->zone?->nom))<span class="mp-ou"><x-ico name="pin" size="15" /> <span>Monte à {{ $ou }}@if ($avantC = $r->arretAvant()) <b class="mp-avant">(avant : {{ $avantC }})</b>@endif</span></span>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <p class="hint">Le bouton d’appel joint le passager s’il a donné son numéro, sinon la personne qui a réservé. Ne partagez pas cette liste.</p>
        @endif
    @endif

    <style>
        .mp-tete { background: var(--brand); color: #fff; border-radius: 20px; padding: 18px; margin-bottom: 14px; }
        .mp-tete h2 { margin: 0 0 4px; color: #fff; }
        .mp-tete p { margin: 0 0 2px; font-size: 14.5px; color: rgba(255,255,255,.85); }
        .mp-nb { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 12px; }
        .mp-nb span { display: grid; text-align: center; background: rgba(255,255,255,.1); border-radius: 12px; padding: 8px 4px; font-size: 13px; }
        .mp-nb b { font-size: 1.4rem; }
        .mp-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
        .mp-actions .btn:first-child { flex: 1; justify-content: center; }
        .mp-route { margin-bottom: 16px; } .mp-route h3 { margin: 0 0 4px; font-size: 1.05rem; } .mp-route ol { list-style: none; margin: 0; padding: 0; }
        .mp-route li { display: flex; align-items: center; gap: 12px; padding: 10px 0; } .mp-route li + li { border-top: 1px solid var(--line); }
        .mp-route time { flex: none; width: 52px; font: 700 15px var(--body); color: var(--brand); }
        .mp-arret .mp-ou { flex-basis: 100%; display: flex; gap: 6px; margin-top: -4px; font-size: 13.5px; line-height: 1.35; } .mp-ou svg { flex: none; margin-top: 1px; color: var(--accent-dark); }
        .mp-arret li { flex-wrap: wrap; }
        .mp-arret { margin-bottom: 12px; } .mp-avant { color: var(--accent-dark); font-weight: 600; }
        .mp-chg { margin-bottom: 16px; } .mp-chg h3 { margin: 0 0 4px; font-size: 1.05rem; } .mp-chg ul { list-style: none; margin: 0; padding: 0; }
        .mp-chg li { display: flex; align-items: center; gap: 12px; padding: 10px 0; } .mp-chg li + li { border-top: 1px solid var(--line); } .mp-chg .mp-apres { color: var(--fg); font-weight: 600; }
        .mp-arret h3 { margin: 0; font-size: 1.05rem; }
        .mp-arret > p { margin: 2px 0 0; font-size: 14px; }
        .mp-arret ul { list-style: none; margin: 8px 0 0; padding: 0; }
        .mp-arret li { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-top: 1px solid var(--line); }
        .mp-nom { flex: 1; min-width: 0; display: grid; overflow-wrap: anywhere; }
        .mp-nom small { color: var(--muted); font-size: 13px; }
        .mp-tel { flex: none; width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; border: 1px solid var(--line); color: var(--brand); }
    </style>
</div>
