<?php

namespace App\Livewire\Vip;

use App\Actions\Vip\GererReservationVip;
use App\Enums\StatutVip;
use App\Models\ReservationVip;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Suivi d'une réservation de transport privé par le client : statut, devis, paiement (total, acompte, solde). */
#[Layout('components.layouts.site')]
#[Title('Mon transport privé')]
class Suivi extends Component
{
    #[Locked]
    public int $vipId;

    public function mount(ReservationVip $reservationVip): void
    {
        abort_unless(auth()->user()->estAdmin() || $reservationVip->user_id === auth()->id(), 404);
        $this->vipId = $reservationVip->id;
    }

    #[Computed]
    public function vip(): ReservationVip
    {
        $vip = ReservationVip::with(['categorie', 'evenement', 'vehicule', 'conducteur', 'paiements' => fn ($q) => $q->latest('id')])->findOrFail($this->vipId);
        abort_unless(auth()->user()->estAdmin() || $vip->user_id === auth()->id(), 404);

        return $vip;
    }

    public function accepterDevis(GererReservationVip $gerer): void
    {
        $gerer->accepterDevis($this->vip, auth()->user());
        unset($this->vip);
    }

    public function payer(GererReservationVip $gerer, string $choix = 'total')
    {
        $paiement = $gerer->creerPaiement($this->vip, auth()->user(), in_array($choix, ['total', 'acompte'], true) ? $choix : 'total');

        return $this->redirectRoute('reservations.show', $paiement);
    }

    public function annuler(GererReservationVip $gerer): void
    {
        $gerer->annuler($this->vip, auth()->user(), 'Annulée par le client');
        unset($this->vip);
    }

    public function render()
    {
        return view('livewire.vip.suivi', ['etapes' => [
            StatutVip::Demande->value => 'Demande',
            StatutVip::AttentePaiement->value => 'Paiement',
            StatutVip::Confirmee->value => 'Confirmée',
            StatutVip::VehiculeAffecte->value => 'Véhicule',
            StatutVip::Terminee->value => 'Terminée',
        ]]);
    }
}
