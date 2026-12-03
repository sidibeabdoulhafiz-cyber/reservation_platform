<?php

namespace App\Livewire\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Suivi en direct pour un passager payé : où est le car, où est son arrêt, et (dans son navigateur seulement)
 * où il se trouve lui-même. La position du client n'est jamais envoyée au serveur.
 */
class SuiviCar extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $reservationId;

    public function mount(int $reservationId): void
    {
        $r = Reservation::findOrFail($reservationId);
        $this->authorize('view', $r);
        abort_unless($r->statut === ReservationStatus::Payee && $r->depart_id, 403);
        $this->reservationId = $r->id;
    }

    /** Données publiées vers la carte (aucune donnée sur les autres passagers ni le chauffeur). */
    public function donnees(): array
    {
        $r = Reservation::with(['depart.tarifs.zone', 'zone'])->findOrFail($this->reservationId);
        $this->authorize('view', $r);
        $d = $r->depart;
        $arret = $d?->tarifs->firstWhere('zone_id', $r->zone_id);

        return [
            'arret' => $arret && $arret->lat !== null ? [
                'lat' => (float) $arret->lat, 'lng' => (float) $arret->lng,
                'nom' => trim(($r->zone?->nom ?? 'Votre arrêt').($arret->point_rdv ? ' · '.$arret->point_rdv : '')),
            ] : null,
            'car' => $d?->positionRecente(),
            'enRoute' => (bool) $d?->enRoute(),
            'parti' => (bool) $d?->parti_at,
            'arrive' => (bool) $d?->arrive_at,
        ];
    }

    public function render()
    {
        $data = $this->donnees();
        $this->dispatch('suivi-car-maj', data: $data);

        return view('livewire.reservations.suivi-car', ['data' => $data]);
    }
}
