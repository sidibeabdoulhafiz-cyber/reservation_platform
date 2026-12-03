<section class="panel noprint suivi-car" wire:poll.{{ $data['enRoute'] ? '15s' : '60s' }}
    x-data="suiviCar(@js($data))" x-on:suivi-car-maj.window="maj($event.detail.data)">
    <h3 style="margin-top:0">Où est mon car ?</h3>

    @if ($data['arrive'])
        <p>Le car est arrivé à destination.</p>
    @elseif ($data['enRoute'] && $data['car'])
        <p x-text="texteCar">Le car est en route.</p>
    @elseif ($data['enRoute'])
        <p>Le car est parti. Sa position s’affichera dès que le chauffeur la partage.</p>
    @else
        <p>Le suivi en direct démarre quand le chauffeur appuie sur « Je suis parti ».</p>
    @endif

    <div x-ref="carte" class="suivi-carte" wire:ignore @if (! $data['arret'] && ! $data['car']) hidden @endif></div>

    @if ($data['arret'])
        <p x-show="texteMoi" x-text="texteMoi" style="font-weight:600"></p>
        <button type="button" class="btn btn-ghost" x-on:click="meLocaliser()" x-show="!suivreMoi">
            <x-ico name="navigation" size="18" /> Voir ma distance jusqu’à l’arrêt
        </button>
        <p class="hint" style="margin:.4rem 0 0">Votre position reste sur votre téléphone : elle n’est jamais envoyée à CotaTrans ni au chauffeur.</p>
    @else
        <p class="hint">La position exacte de l’arrêt n’est pas encore renseignée.</p>
    @endif
</section>
