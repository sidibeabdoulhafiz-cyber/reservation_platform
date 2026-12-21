<?php

namespace App\Livewire\Conducteur;

use App\Models\Depart;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.site')]
#[Title('Mes trajets')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()?->estConducteur(), 403);
    }

    /** @return Collection<int, Depart> */
    #[Computed]
    public function departs(): Collection
    {
        return Depart::query()->with(['evenement', 'vehicule', 'tarifs.zone'])
            ->withSum(['reservations as passagers_payes' => fn ($q) => $q->attendues()->dansLeVehicule()], 'quantite')
            ->where('conducteur_id', Auth::id())
            ->where('statut', '!=', 'annule')
            ->where('depart_at', '>=', now()->subDays(2))
            ->orderBy('depart_at')->get();
    }

    #[Computed]
    public function vehicule(): ?\App\Models\Vehicule
    {
        return \App\Models\Vehicule::where('conducteur_id', Auth::id())->first()
            ?? $this->departs->first(fn ($d) => $d->vehicule)?->vehicule;
    }

    public function render()
    {
        return view('livewire.conducteur.index');
    }
}
