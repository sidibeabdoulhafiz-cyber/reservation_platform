<?php

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\User;
use App\Support\Alertes;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * « Je n'ai pas annulé, j'ai continué avec CotaTrans » : réponse d'un client à la question sur son remboursement.
 * Départ passé et rien envoyé : rien à rembourser, il sort de la liste. Départ à venir, ou remboursement déjà noté : l'équipe décide.
 */
class ContinuerVoyage
{
    public function __construct(private LeverAnnulation $lever) {}

    public function clientDit(Reservation $reservation, User $client): bool
    {
        abort_unless((int) $reservation->user_id === (int) $client->getKey(), 403);

        return DB::transaction(function () use ($reservation, $client) {
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
            if (! $r->remboursementAConfirmer() || ! $r->peutAvoirContinue() || $r->rembourse_client === Reservation::RESTE) {
                return false;
            }
            $r->update(['rembourse_client' => Reservation::RESTE, 'rembourse_client_at' => now(), 'preuve_envoi_at' => null]);
            $solde = ! $r->rembourse_at && $this->solder($r);
            Audit::noter('reservation.client_a_continue', 'Le client dit avoir continué avec CotaTrans : '.$r->ref, $r, ['montant' => (int) $r->montant, 'sorti_des_remboursements' => $solde], null, $client);
            $texte = $r->ref.', départ '.$r->depart->nom.' du '.$r->depart->depart_at->format('d/m').'. '.match (true) {
                $solde => 'Rien à rembourser : il est sorti de la liste.',
                (bool) $r->rembourse_at => 'Vous l’aviez noté « Remboursé » : à vérifier dans Remboursements.',
                default => 'Son départ n’a pas encore eu lieu : validez sa place avec « Voyage maintenu ».',
            };
            DB::afterCommit(fn () => User::where('role', 'admin')->where('actif', true)->get()
                ->each(fn ($u) => rescue(fn () => Alertes::envoyer($u, ($client->name ?: 'Un client').' a continué avec CotaTrans', $texte, url('/admin/remboursements'), ['tag' => 'reste-'.$r->id]))));

            return true;
        }, 3);
    }

    /** « Remboursé » avait été coché, mais aucun argent n'est parti : on retire ce remboursement. */
    public function corriger(Reservation $reservation, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);

        return DB::transaction(function () use ($reservation, $admin) {
            // Sans événement Eloquent : la réponse du client est gardée.
            if (! Reservation::whereKey($reservation->getKey())->where('rembourse_client', Reservation::RESTE)->whereNotNull('rembourse_at')->toBase()
                ->update(['rembourse_at' => null, 'remboursement_a_faire' => true])) {
                return false;
            }
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
            $this->solder($r, $admin);
            Audit::noter('reservation.remboursement_retire', 'Aucun remboursement envoyé, le client a voyagé : '.$r->ref, $r, ['montant' => (int) $r->montant], null, $admin);

            return true;
        }, 3);
    }

    /** Départ passé : plus rien à rembourser. */
    private function solder(Reservation $r, ?User $admin = null): bool
    {
        if (! $r->depart->parti_at && ! $r->depart->depart_at->isPast()) {
            return false;
        }

        return $this->lever->maintenirApresDepart($r, $admin)
            // Son départ d'origine a été annulé et il est monté ailleurs : la réservation reste annulée, sans remboursement.
            || $r->update(['remboursement_a_faire' => false]);
    }
}
