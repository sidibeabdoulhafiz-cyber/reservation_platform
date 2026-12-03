<div class="narrow">
    <header class="page-head">
        <div>
            <p class="kicker" style="margin:0 0 4px">Espace conducteur</p>
            <h1>Mes trajets</h1>
        </div>
    </header>

    @forelse ($this->departs as $d)
        <a href="{{ route('conducteur.trajet', $d) }}" class="card" style="display:block;margin-bottom:12px;padding:16px">
            <strong>Départ {{ $d->nom }}</strong> · {{ $d->evenement?->titre }}<br>
            {{ $d->depart_at->translatedFormat('l j F, H\hi') }} · {{ $d->vehicule?->nom ?? 'Véhicule' }}<br>
            <small>{{ $d->arrive_at ? 'Arrivé' : ($d->parti_at ? 'En route' : 'À venir') }}</small>
        </a>
    @empty
        <p>Aucun trajet ne vous est attribué pour le moment.</p>
    @endforelse
</div>
