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
                <span style="flex-basis:100%;font-weight:700">{{ $c['consigne'] }}</span>
                @if ($c['clientNon'])<span class="fort" style="flex-basis:100%">Le client dit ne pas être encore remboursé ({{ $c['clientNon'] }})</span>@endif
                @if ($c['clientReste'])<span class="fort" style="flex-basis:100%">Dit continuer avec CotaTrans ({{ $c['clientReste'] }}) : ne le remboursez pas avant de l’avoir vérifié</span>@endif
                @if ($c['reprise'])
                    <span style="flex-basis:100%;font-size:.87rem;font-weight:600">{{ $c['reprise'] === 'attente' ? 'Voyage maintenu : attend sa confirmation' : 'A répondu : préfère être remboursé' }}@if ($c['whatsapp']) · <a href="{{ $c['whatsapp'] }}" target="_blank" rel="noopener" style="text-decoration:underline">Relancer sur WhatsApp</a>@endif</span>
                @endif
                @if ($reprenables->contains($c['id']))
                    {{ ($this->leverUnAction)(['r' => $c['id'], 'prevenu' => $c['reprise'] === 'attente']) }}
                @endif
                @if ($reprenables->contains($c['id']) || $c['voyageFait'])
                    {{ ($this->reactiverAction)(['r' => $c['id']]) }}
                @endif
                {{ ($this->rembourseAction)(['r' => $c['id']]) }}
            @endif
        </li>
    @endforeach
</ul>
