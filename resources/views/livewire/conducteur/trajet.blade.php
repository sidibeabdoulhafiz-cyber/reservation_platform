@php
    $d = $depart;
    $q = fn ($t) => urlencode($t.' Côte d’Ivoire');
@endphp
<div class="narrow">
    <header class="page-head">
        <div>
            <p class="kicker" style="margin:0 0 4px">Espace conducteur</p>
            <h1>{{ $d->evenement?->titre }}</h1>
            <p>{{ $d->depart_at->translatedFormat('l j F, H\hi') }} · {{ $d->vehicule?->nom }}{{ $d->vehicule?->immatriculation ? ' ('.$d->vehicule->immatriculation.')' : '' }}</p>
        </div>
    </header>

    <div class="card" style="padding:16px;margin-bottom:16px">
        <strong>{{ $s['vendues'] }} / {{ $s['total'] }}</strong> places réservées (payées)
    </div>

    <h2>Arrêts</h2>
    @forelse ($d->tarifs as $t)
        @php $lieu = trim(($t->point_rdv ?: '').' '.($t->zone?->nom ?: '')); @endphp
        <div class="card" style="padding:14px;margin-bottom:10px">
            <strong>{{ $t->zone?->nom }}</strong>{{ $t->heure_ramassage ? ' · '.substr((string) $t->heure_ramassage, 0, 5) : '' }}<br>
            {{ $t->point_rdv }}<br>
            <small>{{ (int) ($s['parZone'][$t->zone_id] ?? 0) }} passager(s)</small><br>
            @if ($lieu !== '')
                <a href="https://www.openstreetmap.org/search?query={{ $q($lieu) }}" target="_blank" rel="noopener">Carte (OpenStreetMap)</a> ·
                <a href="https://www.google.com/maps/search/?api=1&query={{ $q($lieu) }}" target="_blank" rel="noopener">Google Maps</a> ·
                <a href="https://waze.com/ul?q={{ $q($lieu) }}&navigate=yes" target="_blank" rel="noopener">Waze</a>
            @endif
        </div>
    @empty
        <p>Aucun arrêt configuré.</p>
    @endforelse

    <div style="display:grid;gap:10px;margin-top:20px">
        @if ($d->arrive_at)
            <p><strong>Arrivé à {{ $d->arrive_at->format('H\hi') }}.</strong> Merci !</p>
        @elseif ($d->parti_at)
            <p>Parti à {{ $d->parti_at->format('H\hi') }}.</p>
            <button type="button" class="btn" wire:click="arrive" wire:loading.attr="disabled" wire:confirm="Prévenir les passagers que vous êtes arrivé ?">Arrivé</button>
        @else
            <button type="button" class="btn" wire:click="parti" wire:loading.attr="disabled" wire:confirm="Prévenir les passagers que vous êtes parti ?">Je suis parti</button>
        @endif
    </div>
    <p><small>Les passagers sont prévenus par e-mail. Les montants ne sont jamais affichés ici.</small></p>
</div>
