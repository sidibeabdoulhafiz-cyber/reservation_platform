<div class="narrow">
    <header class="page-head">
        <div>
            <p class="kicker" style="margin:0 0 4px">Espace conducteur</p>
            <h1>Mes trajets</h1>
        </div>
    </header>

    @php $monVehicule = \App\Models\Vehicule::where('conducteur_id', auth()->id())->first(); @endphp
    <a href="{{ route('conducteur.profil') }}" class="card" style="display:flex;align-items:center;gap:12px;margin-bottom:16px;padding:14px 16px;text-decoration:none">
        <x-ico name="bus" size="24" />
        <span style="flex:1;display:grid">
            <b>Mon profil et mon véhicule</b>
            <small style="color:var(--muted)">{{ $monVehicule ? $monVehicule->nom.' · '.($monVehicule->immatriculation ?: 'plaque à renseigner') : 'À compléter : couleur, immatriculation, photo' }}</small>
        </span>
        <x-ico name="arrow-right" size="18" />
    </a>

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
