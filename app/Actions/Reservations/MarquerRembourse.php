<?php

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** L'administrateur confirme avoir réellement remboursé le client. Aucun argent n'est envoyé ici. */
class MarquerRembourse
{
    public function handle(Reservation $reservation, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);
        // Une seule fois, même avec deux administrateurs en même temps.
        $fait = DB::transaction(function () use ($reservation) {
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->first();
            $fait = Reservation::whereKey($reservation->getKey())->where('remboursement_a_faire', true)->whereNull('rembourse_at')
                ->update(['rembourse_at' => now(), 'remboursement_a_faire' => false]);
            if ($fait && $r) {
                LeverAnnulation::rendrePlaces($r, 'non');   // places gardées pour rien : remises en vente
            }

            return $fait;
        });
        if ($fait) {
            Audit::noter('reservation.remboursee', 'Remboursement confirmé : '.$reservation->ref, $reservation, ['montant' => (int) $reservation->montant]);
        }

        return (bool) $fait;
    }
}
