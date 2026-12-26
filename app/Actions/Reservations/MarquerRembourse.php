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
        // Le client sera invité une fois à confirmer qu'il a reçu l'argent.
        $fait = $this->noter($reservation, ['rembourse_reference' => null, 'rembourse_preuve' => null, 'preuve_envoi_at' => null, 'preuve_envoyee_at' => null, 'reclamation_close_at' => null,
            'rembourse_client' => null, 'rembourse_client_at' => null, 'rembourse_question_at' => null, 'suivi_rappel_at' => null]);
        if ($fait) {
            Audit::noter('reservation.remboursee', 'Remboursement confirmé : '.$reservation->ref, $reservation, ['montant' => (int) $reservation->montant]);
        }

        return $fait;
    }

    /**
     * Le client répond lui-même. Pas encore noté : « Oui » le sort de « À rembourser », « Non » l'y garde, signalé.
     * Déjà noté par l'équipe : « Oui » confirme, « Non » ouvre une réclamation (page à part, il ne revient pas dans « À rembourser »).
     */
    public function reponseClient(Reservation $reservation, User $client, bool $oui): bool
    {
        abort_unless((int) $reservation->user_id === (int) $client->getKey(), 403);
        $reponse = ['rembourse_client' => $oui ? 'oui' : 'non', 'rembourse_client_at' => now()];
        if (Reservation::whereKey($reservation->getKey())->whereNotNull('rembourse_at')->exists()) {
            $fait = (bool) Reservation::whereKey($reservation->getKey())->whereNotNull('rembourse_at')->whereNull('reclamation_close_at')
                ->where(fn ($q) => $q->whereNull('rembourse_client')->orWhere('rembourse_client', 'non'))->update($reponse);
        } elseif ($oui) {
            $fait = $this->noter($reservation, $reponse);
        } else {
            $fait = (bool) Reservation::whereKey($reservation->getKey())->where('remboursement_a_faire', true)->whereNull('rembourse_at')->update($reponse);
        }
        if ($fait) {
            Audit::noter('reservation.remboursement_client', ($oui ? 'Le client confirme avoir été remboursé : ' : 'Le client dit ne pas avoir reçu son remboursement : ').$reservation->ref, $reservation, ['montant' => (int) $reservation->montant], null, $client);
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

    /**
     * Fin d'une réclamation : 'recu' (l'argent est bien arrivé, dossier clos), 'refaire' (le virement n'est pas passé : retour dans « À rembourser »).
     */
    public function reglerReclamation(Reservation $reservation, User $admin, string $issue): bool
    {
        abort_unless($admin->estAdmin(), 403);
        $q = Reservation::whereKey($reservation->getKey())->reclamees()->whereNull('reclamation_close_at');
        $fait = (bool) match ($issue) {
            'recu' => $q->update(['reclamation_close_at' => now()]),
            'refaire' => $q->update(['rembourse_at' => null, 'remboursement_a_faire' => true, 'rembourse_client' => 'non', 'rembourse_question_at' => now()]),
            default => false,
        };
        if ($fait) {
            Audit::noter('reservation.reclamation_reglee', ['recu' => 'Réclamation réglée, l’argent est arrivé : ', 'refaire' => 'Remboursement à refaire : '][$issue].$reservation->ref,
                $reservation, ['montant' => (int) $reservation->montant], null, $admin);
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
