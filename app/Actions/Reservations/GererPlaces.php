<?php

namespace App\Actions\Reservations;

use App\Enums\BilletStatus;
use App\Enums\ReservationType;
use App\Models\Billet;
use App\Models\Depart;
use App\Models\Reservation;
use App\Models\TypeBillet;
use Illuminate\Validation\ValidationException;

class GererPlaces
{
    public function bloquer(Reservation $reservation, ?int $quantite = null): void
    {
        $n = $quantite ?? $reservation->quantite;
        $this->ajuster($reservation, $n);
    }

    public function liberer(Reservation $reservation, ?int $quantite = null): void
    {
        $n = $quantite ?? $reservation->quantite;
        $this->ajuster($reservation, -$n);
    }

    public function ajuster(Reservation $reservation, int $delta): void
    {
        // Transport privé : aucune place de car ni quota de billets (le véhicule entier est réservé à part).
        if ($delta === 0 || in_array($reservation->type, [ReservationType::Vip, ReservationType::Groupe], true)) {
            return;
        }

        // Groupe qui attend un véhicule supplémentaire : il ne prend aucune place dans le véhicule du départ.
        if ($reservation->renfort_at) {
            return;
        }

        if ($reservation->type === ReservationType::Transport) {
            $this->ajusterDepart((int) $reservation->depart_id, $delta);

            return;
        }

        $this->ajusterTypeBillet((int) $reservation->type_billet_id, $delta);
    }

    /** @return list<int> les $n premiers sièges libres du véhicule */
    public function siegesLibres(Depart $depart, int $n): array
    {
        // Un billet annulé ne garde pas son siège : sa place a déjà été remise en vente.
        Billet::where('depart_id', $depart->id)->where('statut', BilletStatus::Annule->value)->whereNotNull('siege')->update(['siege' => null]);
        $pris = Billet::where('depart_id', $depart->id)->whereNotNull('siege')->lockForUpdate()->pluck('siege')->all();
        $libres = array_slice(array_values(array_diff(range(1, max(1, (int) $depart->places_total)), $pris)), 0, $n);

        if (count($libres) < $n) {
            throw ValidationException::withMessages(['places' => 'Impossible d\'attribuer assez de sièges sur ce véhicule.']);
        }

        return $libres;
    }

    private function ajusterDepart(int $departId, int $delta): void
    {
        $depart = Depart::whereKey($departId)->lockForUpdate()->firstOrFail();

        $nouveau = $depart->places_reservees + $delta;

        if ($nouveau < 0) {
            $nouveau = 0;
        }

        if ($nouveau > $depart->places_total) {
            throw ValidationException::withMessages([
                'quantite' => 'Il ne reste plus assez de places sur ce départ.',
            ]);
        }

        $depart->update(['places_reservees' => $nouveau]);
    }

    private function ajusterTypeBillet(int $typeBilletId, int $delta): void
    {
        $type = TypeBillet::whereKey($typeBilletId)->lockForUpdate()->firstOrFail();

        $nouveau = $type->vendus + $delta;

        if ($nouveau < 0) {
            $nouveau = 0;
        }

        if ($nouveau > $type->quota) {
            throw ValidationException::withMessages([
                'quantite' => 'Il ne reste plus assez de billets dans cette catégorie.',
            ]);
        }

        $type->update(['vendus' => $nouveau]);
    }
}
