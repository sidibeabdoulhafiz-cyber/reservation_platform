<x-filament-widgets::widget wire:poll.120s>
    @php $f = fn ($n) => number_format($n, 0, ',', ' ').' F'; @endphp
    <x-filament::section icon="heroicon-o-wallet" heading="Argent sur SasPay" description="Lecture seule : aucun retrait n’est possible depuis CotaTrans.">
        <style>
            .arg { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); }
            .arg > div { padding: 12px 14px; border-radius: 12px; border: 1px solid rgba(128,128,128,.25); }
            .arg small, .arg b { display: block; } .arg small { font-size: .87rem; opacity: .75; }
            .arg b { font-size: 1.45rem; font-variant-numeric: tabular-nums; }
            .arg .non { color: #dc2626; opacity: 1; font-weight: 600; } .arg .oui { color: #15803d; opacity: 1; font-weight: 600; }
            .dark .arg .non { color: #f87171; } .dark .arg .oui { color: #4ade80; }
            .arg-l { list-style: none; margin: 14px 0 0; padding: 0; display: grid; gap: 8px; }
            .arg-l li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; padding: 10px 14px; border-radius: 12px; border: 1px solid #FB7212; border-left-width: 4px; }
            .arg-l span { display: block; font-size: .87rem; opacity: .8; }
            .arg-p { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 14px; }
        </style>
        @if ($solde)
            <div class="arg">
                <div><small>Disponible</small><b>{{ $f($solde['disponible']) }}</b><small>Utilisable maintenant</small></div>
                <div><small>En attente</small><b>{{ $f($solde['attente']) }}</b><small>Encaissé, pas encore disponible</small></div>
                <div><small>À rembourser aux clients</small><b>{{ $f($aRembourser) }}</b>
                    @if ($aRembourser === 0)<small>Rien à rembourser</small>
                    @elseif ($solde['disponible'] >= $aRembourser)<small class="oui">Vous avez assez (hors frais d’envoi)</small>
                    @else<small class="non">Il manque {{ $f($aRembourser - $solde['disponible']) }}</small>@endif
                </div>
            </div>
            @if ($solde['bloque'])<p style="margin:12px 0 0;font-weight:700;color:#dc2626">SasPay a bloqué les sorties d’argent de votre compte. Contactez-les.</p>@endif
            @if ($solde['test'])<p style="margin:12px 0 0">Clé d’essai : ce n’est pas du vrai argent.</p>@endif
        @else
            <p style="margin:0">{{ $configure ? 'Solde pas encore lu. Cliquez sur « Actualiser ».' : 'SasPay n’est pas relié.' }}</p>
        @endif

        @if ($aClasser->isNotEmpty())
            <h3 style="font-weight:700;margin:18px 0 0">À classer ({{ $aClasser->count() }})</h3>
            <ul class="arg-l">
                @foreach ($aClasser as $s)
                    <li wire:key="sortie-{{ $s->id }}">
                        <div><strong>{{ ucfirst(\App\Filament\Support\ClassementSortie::montant($s)) }}</strong><span>{{ $s->fait_at?->locale('fr')->translatedFormat('l j F à H\hi') }} · {{ \App\Models\SortieArgent::SOURCES[$s->source] ?? '' }}</span></div>
                        {{ ($this->classerAction)(['s' => $s->id]) }}
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="arg-p">
            @if ($configure){{ $this->actualiserAction }}@endif
            {{ $this->noterAction }}
            <x-filament::button tag="a" :href="\App\Filament\Pages\Comptabilite::getUrl()" size="sm" color="gray" icon="heroicon-o-calculator">Comptabilité</x-filament::button>
            @if ($solde)<span style="font-size:.87rem;opacity:.75">{{ $solde['erreur'] ? 'SasPay ne répond pas. Dernier solde connu : ' : 'Lu ' }}{{ \Illuminate\Support\Carbon::createFromTimestamp($solde['at'], config('app.timezone'))->locale('fr')->diffForHumans() }}</span>@endif
        </div>
        @if ($aPresenter)<div wire:init="mountAction('classer', { s: {{ $aPresenter }} })"></div>@endif
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-widgets::widget>
