<?php

namespace App\Livewire\Controle;

use App\Enums\BilletStatus;
use App\Models\Billet;
use App\Models\ChangementArret;
use App\Models\Depart;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Espace de l'agent de bord : les clients du ou des véhicules qui lui sont confiés, visibles dès l'affectation. */
#[Layout('components.layouts.site')]
#[Title('Mes passagers')]
class MesPassagers extends Component
{
    #[Url(as: 'depart')]
    public int|string $departId = 0;

    public function mount(): void
    {
        abort_unless(Auth::user()?->peutScanner(), 403);
    }

    /** Départs confiés à cet agent (tous pour un administrateur), du plus proche au plus lointain, jusqu'à 24 h après. */
    #[Computed]
    public function departs(): Collection
    {
        return Depart::query()->with(['evenement', 'vehicule', 'conducteur', 'tarifs.zone'])
            ->when(! Auth::user()->estAdmin(), fn ($q) => $q->confieA((int) Auth::id()))
            ->where('statut', '!=', 'annule')
            ->whereRaw('coalesce(retour_at, depart_at) >= ?', [now()->subHours(24)])
            ->orderBy('depart_at')->limit(100)->get();
    }

    /** Toujours choisi dans la liste ci-dessus : un numéro de départ d'un autre agent dans l'adresse ne donne rien. */
    #[Computed]
    public function depart(): ?Depart
    {
        return $this->departs->firstWhere('id', (int) $this->departId) ?? $this->departs->first();
    }

    /** @return Collection<int, Collection> billets par arrêt, dans l'ordre de passage du car */
    #[Computed]
    public function parArret(): Collection
    {
        $d = $this->depart;
        if (! $d) {
            return collect();
        }
        $ordre = $d->tarifs->pluck('zone_id')->flip();

        return Billet::query()->where('depart_id', $d->id)->where('statut', '!=', BilletStatus::Annule->value)
            ->whereHas('reservation', fn ($q) => $q->attendues()->dansLeVehicule())
            ->with(['reservation:id,ref,user_id,zone_id,statut,jour_j_at,montant,quantite', 'reservation.user:id,name,tel', 'reservation.zone:id,nom', 'reservation.dernierChangementArret.ancienneZone'])
            ->orderBy('nom_passager')->get()
            ->groupBy(fn (Billet $b) => (int) $b->reservation->zone_id)
            ->sortBy(fn ($g, $zone) => $ordre[$zone] ?? 999);
    }

    /** Points de ramassage demandés ou changés dans ce car. */
    #[Computed]
    public function changements(): Collection
    {
        $id = $this->depart?->id;

        return $id ? ChangementArret::query()->with(['reservation.user:id,name', 'depart.tarifs.zone', 'ancienneZone', 'nouvelleZone'])
            ->where('depart_id', $id)
            ->whereIn('statut', [ChangementArret::DEMANDE, ChangementArret::ACCEPTE])
            ->whereHas('reservation', fn ($q) => $q->attendues())->latest('id')->limit(30)->get() : collect();
    }

    public function render()
    {
        abort_unless(Auth::user()?->peutScanner(), 403);

        return view('livewire.controle.mes-passagers');
    }
}
