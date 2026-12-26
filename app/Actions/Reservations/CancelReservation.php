<?php

namespace App\Actions\Reservations;

use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelReservation
{
    /**
     * L'admin peut tout annuler ; le client peut annuler sa propre réservation tant qu'elle est « à payer ».
     */
    public function handle(Reservation $reservation, User $acteur): Reservation
    {
        $estClient = ! $acteur->estAdmin();
        abort_if($estClient && $reservation->user_id !== $acteur->id, 403);

        return DB::transaction(function () use ($reservation, $estClient, $acteur) {
            $locked = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if ($estClient && $locked->statut !== ReservationStatus::APayer) {
                abort(403, 'Cette réservation ne peut plus être annulée.');
            }
            $jourJ = $locked->aEncaisser();
            if ($estClient && $jourJ && ! $locked->annulableParClient()) {
                throw ValidationException::withMessages(['annulation' => 'Le départ est passé : cette réservation ne peut plus être annulée ici. Contactez-nous.']);
            }

            if ($locked->statut === ReservationStatus::Annulee || $locked->statut === ReservationStatus::Expiree) {
                return $locked;
            }

            if (in_array($locked->statut, [ReservationStatus::APayer, ReservationStatus::EnVerification, ReservationStatus::Payee], true)) {
                app(GererPlaces::class)->liberer($locked);
            }

            $locked->billets()->update([
                'statut' => BilletStatus::Annule,
            ]);
            // Jour J jamais encaissé : les sièges redeviennent libres pour les autres clients.
            if ($locked->jour_j_at && $locked->statut !== ReservationStatus::Payee) {
                $locked->billets()->update(['siege' => null]);
            }

            // Déjà payée et pas encore remboursée : elle entre dans « Remboursements à faire », pour ne jamais être oubliée.
            $aRembourser = $locked->statut === ReservationStatus::Payee && (int) $locked->montant > 0 && ! $locked->rembourse_at;
            $locked->update([
                'statut' => ReservationStatus::Annulee,
                'expire_at' => null,
                'annulee_client_at' => $estClient ? now() : null,
                'remboursement_a_faire' => $aRembourser || $locked->remboursement_a_faire,
            ]);

            // Paiement à la montée : l'équipe est prévenue, rien n'entre dans « Remboursements ».
            if ($estClient && $jourJ) {
                Audit::noter('reservation.annulee_par_client', 'Annulée par le client, rien à rembourser : '.$locked->ref, $locked, ['places' => (int) $locked->quantite], null, $acteur);
                DB::afterCommit(fn () => rescue(fn () => Notifier::annuleeParClient($locked->fresh(['user', 'depart']))));
            }
            if (! $estClient) {
                Audit::noter('reservation.annulee_par_admin', 'Réservation annulée par un administrateur : '.$locked->ref, $locked, [
                    'montant' => (int) $locked->montant, 'a_rembourser' => $aRembourser,
                ], null, $acteur);
            }

            return $locked;
        });
    }
}
