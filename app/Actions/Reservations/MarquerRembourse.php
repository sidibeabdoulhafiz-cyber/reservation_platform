<?php

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** L'administrateur, ou le client lui-même, confirme le remboursement. Aucun argent n'est envoyé ici. */
class MarquerRembourse
{
    public function handle(Reservation $reservation, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);
        $fait = $this->noter($reservation);
        if ($fait) {
            Audit::noter('reservation.remboursee', 'Remboursement confirmé : '.$reservation->ref, $reservation, ['montant' => (int) $reservation->montant]);
        }

        return $fait;
    }

    /** Le client répond lui-même. « Oui » : il sort de la liste « À rembourser ». « Non » : il y reste, signalé. */
    public function reponseClient(Reservation $reservation, User $client, bool $oui): bool
    {
        abort_unless((int) $reservation->user_id === (int) $client->getKey(), 403);
        $reponse = ['rembourse_client' => $oui ? 'oui' : 'non', 'rembourse_client_at' => now()];
        if ($oui) {
            $fait = $this->noter($reservation, $reponse);
        } else {
            $fait = (bool) Reservation::whereKey($reservation->getKey())->where('remboursement_a_faire', true)->whereNull('rembourse_at')->update($reponse);
        }
        if ($fait) {
            Audit::noter('reservation.remboursement_client', ($oui ? 'Le client confirme avoir été remboursé : ' : 'Le client dit ne pas être encore remboursé : ').$reservation->ref, $reservation, ['montant' => (int) $reservation->montant], null, $client);
        }

        return $fait;
    }

    /** Le client s'est trompé en répondant « Oui » : il revient dans « À rembourser ». La question ne lui est pas reposée. */
    public function remettre(Reservation $reservation, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);
        $fait = (bool) Reservation::whereKey($reservation->getKey())->where('rembourse_client', 'oui')->whereNotNull('rembourse_at')
            ->update(['rembourse_at' => null, 'remboursement_a_faire' => true, 'rembourse_client' => null, 'rembourse_client_at' => null, 'rembourse_question_at' => now()]);
        if ($fait) {
            Audit::noter('reservation.remboursement_remis', 'Remise dans « À rembourser » : '.$reservation->ref, $reservation, ['montant' => (int) $reservation->montant]);
        }

        return $fait;
    }

    private function noter(Reservation $reservation, array $plus = []): bool
    {
        // Une seule fois, même avec deux réponses en même temps.
        return DB::transaction(function () use ($reservation, $plus) {
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->first();
            $fait = Reservation::whereKey($reservation->getKey())->where('remboursement_a_faire', true)->whereNull('rembourse_at')
                ->update(['rembourse_at' => now(), 'remboursement_a_faire' => false] + $plus);
            if ($fait && $r) {
                LeverAnnulation::rendrePlaces($r, 'non');   // places gardées pour rien : remises en vente
            }

            return (bool) $fait;
        });
    }
}
