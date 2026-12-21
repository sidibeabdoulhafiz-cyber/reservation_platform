{{-- Clients d'un groupe : nom, numéro (appel, WhatsApp, copie), montant. $marquer : bouton « Remboursé ». --}}
<ul class="rmb-c">
    @foreach ($clients as $c)
        <li wire:key="cl-{{ $c['id'] }}">
            <span class="rmb-n"><b>{{ $c['nom'] }}</b><small>{{ $c['ref'] }} · {{ $c['places'] }} place{{ $c['places'] > 1 ? 's' : '' }} · {{ $c['paiement'] }}</small></span>
            <span class="rmb-t">
                @if ($c['telLien'])
                    <a href="tel:{{ $c['telLien'] }}">{{ $c['tel'] }}</a>
                    <button type="button" x-data="{ ok: false }" x-on:click="navigator.clipboard.writeText(@js($c['telLien'])).then(() => { ok = true; setTimeout(() => ok = false, 1500) })" x-text="ok ? 'Copié' : 'Copier'">Copier</button>
                @else
                    <a href="mailto:{{ $c['email'] }}">Pas de numéro : {{ $c['email'] }}</a>
                @endif
            </span>
            <strong>{{ number_format($c['montant'], 0, ',', ' ') }} F</strong>
            @if ($marquer ?? false)
                {{ ($this->rembourseAction)(['r' => $c['id']]) }}
            @endif
        </li>
    @endforeach
</ul>
