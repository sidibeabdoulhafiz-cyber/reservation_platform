<x-filament-widgets::widget wire:poll.60s>
    @if ($lignes->isNotEmpty())
        <style>
            .vap { display: grid; gap: 12px; }
            .vap-l { display: flex; flex-wrap: wrap; gap: 14px 18px; align-items: center; padding: 18px; border-radius: 14px; background: #fff7ed; border: 1px solid #fdba74; color: #431407; }
            .vap-l.urgent { background: #b91c1c; border-color: #b91c1c; color: #fff; animation: vap 1.8s ease-out infinite; }
            .vap-t { flex: 1 1 340px; min-width: 0; }
            .vap-t b { display: block; font-size: 1.1rem; font-weight: 800; }
            .vap-t span { display: block; margin-top: 3px; font-size: .92rem; }
            .vap-a { display: flex; flex-wrap: wrap; gap: 8px; }
            @keyframes vap { 0% { box-shadow: 0 0 0 0 rgba(185,28,28,.55); } 100% { box-shadow: 0 0 0 14px rgba(185,28,28,0); } }
            @media (prefers-reduced-motion: reduce) { .vap-l.urgent { animation: none; } }
        </style>
        <div class="vap" role="alert">
            @foreach ($lignes as $l)
                @php $d = $l['depart']; $pl = fn ($n) => $n.' personne'.($n > 1 ? 's' : ''); @endphp
                <div @class(['vap-l', 'urgent' => $l['urgent']]) wire:key="vap-{{ $d->id }}">
                    <x-filament::icon icon="heroicon-o-truck" style="width:38px;height:38px;flex:none" />
                    <div class="vap-t">
                        <b>{{ $l['urgent'] ? 'URGENT : il manque un véhicule pour '.$d->nom : 'Véhicule complet : prévoyez-en un autre pour '.$d->nom }}</b>
                        <span>{{ $d->evenement?->titre }} · {{ $d->depart_at->locale('fr')->translatedFormat('l j F à H\hi') }} ({{ $d->depart_at->locale('fr')->diffForHumans() }}) · {{ $d->vehicule?->nom ?? 'Véhicule' }} : {{ $d->places_reservees }}/{{ $d->places_total }} places prises</span>
                        @if ($l['urgent'])
                            <span><strong>{{ $pl($l['attente']) }} sans véhicule</strong>{{ $l['payees'] ? ' · '.$l['payees'].' ont payé ('.number_format($l['montant'], 0, ',', ' ').' FCFA)' : '' }}{{ $l['enCours'] ? ' · '.$l['enCours'].' en cours de paiement' : '' }}</span>
                        @endif
                    </div>
                    <div class="vap-a">
                        {{ ($this->ajouterAction)(['depart' => $d->id]) }}
                        @if ($l['urgent'])
                            {{ ($this->rembourserAction)(['depart' => $d->id]) }}
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    <x-filament-actions::modals />
</x-filament-widgets::widget>
