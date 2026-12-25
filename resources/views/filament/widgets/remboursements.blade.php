<x-filament-widgets::widget wire:poll.60s>
    @php $f = fn ($n) => number_format($n, 0, ',', ' ').' FCFA'; $p = fn ($n) => $n.' personne'.($n > 1 ? 's' : ''); @endphp
    <x-filament::section icon="heroicon-o-banknotes" heading="Remboursements"
        description="Rien n’est annulé sans vous. Un départ sous {{ $seuil }} % de places prises vous est signalé {{ (int) config('cotatrans.seuil_evaluation_heures', 24) }} h avant : vous le maintenez ou vous l’annulez. Sans décision, il est maintenu.">
        <style>
            .rmb { display: grid; gap: 20px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); }
            .rmb h3 { font-weight: 700; margin: 0 0 10px; }
            .rmb ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
            .rmb li { padding: 12px 14px; border-radius: 12px; border: 1px solid rgba(128,128,128,.25); border-left: 4px solid #FB7212; }
            .rmb li.proche { border-left-color: #dc2626; }
            .rmb li b, .rmb li span { display: block; }
            .rmb li span { font-size: .87rem; opacity: .8; margin-top: 2px; }
            .rmb li .fort { opacity: 1; font-weight: 700; color: #dc2626; }
            .rmb-f { padding: 14px 16px; margin-bottom: 12px; border-radius: 12px; border: 1px solid #0C4173; border-left: 4px solid #0C4173; background: rgba(12,65,115,.08); }
            .rmb-f b, .rmb-f > span { display: block; } .rmb-f > span { font-size: .9rem; margin-top: 3px; }
            .rmb details { margin-top: 8px; }
            .rmb summary { cursor: pointer; font-weight: 600; font-size: .9rem; }
            .rmb ul.rmb-c { gap: 0; margin-top: 8px; }
            .rmb ul.rmb-c li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; padding: 10px 0; border: 0; border-top: 1px solid rgba(128,128,128,.25); border-radius: 0; }
            .rmb .rmb-c li span { opacity: 1; margin: 0; }
            .rmb .rmb-n { flex: 1 1 150px; min-width: 0; }
            .rmb .rmb-n small { display: block; opacity: .7; overflow-wrap: anywhere; }
            .rmb .rmb-t a { font-weight: 700; text-decoration: underline; }
            .rmb .rmb-t button { margin-left: 6px; padding: 2px 8px; border: 1px solid rgba(128,128,128,.5); border-radius: 8px; font-size: .8rem; }
            .rmb .rien { font-size: .9rem; opacity: .7; }
        </style>
        <div class="rmb">
            <div>
                <h3>Départs peu remplis ({{ $imminents->count() }})</h3>
                @foreach ($fusions as $fus)
                    <div class="rmb-f" wire:key="fus-{{ $fus['departs']->pluck('id')->implode('-') }}">
                        <b>Proposition : un seul car pour {{ $fus['departs']->count() }} départs</b>
                        <span>{{ $fus['departs']->first()->evenement?->titre }} · {{ $fus['departs']->first()->depart_at->locale('fr')->translatedFormat('l j F') }}</span>
                        <span>{{ $fus['departs']->map(fn ($x) => $x->nom.' ('.$x->places_reservees.')')->implode(' + ') }}</span>
                        <span><strong>{{ $fus['places'] }} places prises sur {{ $fus['cible']->places_total }}</strong> dans {{ $fus['cible']->vehicule?->nom ?? 'le véhicule du départ '.$fus['cible']->nom }}. Aucun client annulé, chacun garde son arrêt.</span>
                        <div style="margin-top:10px">{{ ($this->fusionnerAction)(['d' => $fus['departs']->pluck('id')->all()]) }}</div>
                    </div>
                @endforeach
                @if ($imminents->isEmpty())
                    <p class="rien">Aucun départ des {{ $jours }} prochains jours n’est peu rempli.</p>
                @else
                    <ul>
                        @foreach ($imminents as $l)
                            @php $d = $l['depart']; @endphp
                            <li @class(['proche' => $l['decision']->lt(now()->addDay())]) wire:key="im-{{ $d->id }}">
                                <b>{{ $d->nom }} · {{ $d->evenement?->titre }}</b>
                                <span>{{ $d->depart_at->locale('fr')->translatedFormat('l j F à H\hi') }} · {{ $d->vehicule?->nom ?? 'Véhicule à affecter' }}</span>
                                <span>{{ $l['comptees'] }} place{{ $l['comptees'] > 1 ? 's' : '' }} prise{{ $l['comptees'] > 1 ? 's' : '' }} sur {{ $d->places_total }} : il en manque {{ $l['manque'] }} pour atteindre {{ $seuil }} %</span>
                                <span class="fort">{{ $l['personnes'] ? 'À rembourser si annulé : '.$p($l['personnes']).', '.$f($l['montant']) : ($l['attente'] ? 'Personne n’a encore confirmé' : 'Personne à rembourser (paiement le jour J)') }}</span>@if ($l['attente'])<span>{{ $p($l['attente']) }} en attente de confirmation (annulation levée)</span>@endif
                                <span>{{ $l['decision']->isPast() ? 'À décider maintenant : départ '.$d->depart_at->locale('fr')->diffForHumans() : 'Vous serez alerté '.$l['decision']->locale('fr')->diffForHumans().' s’il reste peu rempli' }}</span>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px">
                                    {{ ($this->maintenirAction)(['d' => $d->id]) }}
                                    {{ ($this->annulerDepartAction)(['d' => $d->id]) }}
                                </div>
                                @if ($l['clients']->isNotEmpty())
                                    <details wire:ignore.self wire:key="det-{{ $d->id }}">
                                        <summary>Noms et numéros ({{ $l['clients']->count() }})</summary>
                                        @include('filament.widgets.remboursements-clients', ['clients' => $l['clients']])
                                        <a href="{{ route('remboursements.liste', $d) }}" target="_blank" style="font-size:.87rem;text-decoration:underline">Imprimer ou exporter cette liste</a>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div>
                <h3>À rembourser maintenant ({{ $p($personnes) }})</h3>
                @if ($reprises['places'])
                    <div class="rmb-f" wire:key="reprises">
                        <b>{{ $p($reprises['places']) }} : le voyage peut encore avoir lieu</b>
                        <span>Réservations annulées, mais pas encore remboursées. Annulez ces annulations : les clients reçoivent un e-mail, confirment, et leurs QR codes redeviennent valables. Pour une seule personne, utilisez le bouton à côté de son nom.</span>
                        @if ($reprises['attente'])<span><strong>{{ $p($reprises['attente']) }}</strong> déjà prévenue{{ $reprises['attente'] > 1 ? 's' : '' }}, en attente de confirmation.</span>@endif
                        <div style="margin-top:10px">{{ $this->leverAction }}</div>
                    </div>
                @endif
                @if ($groupes->isEmpty())
                    <p class="rien">Aucun remboursement en attente.</p>
                @else
                    <ul>
                        @foreach ($groupes as $nom => $g)
                            <li class="proche" wire:key="rb-{{ $loop->index }}">
                                <b>{{ $nom }}</b>
                                <span class="fort">{{ $p($g->sum('places')) }} · {{ $f($g->sum('montant')) }}</span>
                                @include('filament.widgets.remboursements-clients', ['clients' => $g, 'marquer' => true])
                            </li>
                        @endforeach
                    </ul>
                    <p style="margin:12px 0"><strong>Total : {{ $f($montant) }}</strong></p>
<div style="display:flex;flex-wrap:wrap;gap:8px">
                        <x-filament::button tag="a" :href="route('remboursements.liste')" target="_blank" icon="heroicon-o-printer" size="sm">Imprimer la liste</x-filament::button>
                        <x-filament::button tag="a" :href="route('remboursements.liste', ['format' => 'excel'])" icon="heroicon-o-arrow-down-tray" size="sm" color="gray">Excel</x-filament::button>
                        <x-filament::button tag="a" :href="$lien" size="sm" color="gray">Voir les réservations</x-filament::button>
                    </div>
                @endif
            </div>
        </div>
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-widgets::widget>
