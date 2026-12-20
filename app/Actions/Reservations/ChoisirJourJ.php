<?php

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\PaiementJourJ;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Le client choisit de payer à la montée. La réservation reste « à payer » (elle ne compte pas dans les ventes),
 * ses places restent bloquées jusqu'au voyage et ses billets QR sont émis, avec la mention « à payer à la montée ».
 */
class ChoisirJourJ
{
    public function handle(Reservation $reservation, User $client): Reservation
    {
        abort_unless($reservation->user_id === $client->id, 403);

        return DB::transaction(function () use ($reservation) {
            // Verrou sur le client : deux réservations validées en même temps ne contournent pas la limite de places.
            User::whereKey($reservation->user_id)->lockForUpdate()->first();
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if ($refus = PaiementJourJ::refus($r)) {
                throw ValidationException::withMessages(['jour_j' => $refus]);
            }

            app(ValidatePayment::class)->emettreBillets($r);
            $r->update(['jour_j_at' => now(), 'expire_at' => $r->limiteJourJ()]);
            Audit::noter('reservation.jour_j', 'Paiement le jour J choisi : '.$r->ref, $r, ['montant' => (int) $r->montant, 'places' => (int) $r->quantite]);

            return $r->fresh(['billets', 'user']);
        });
    }
}
