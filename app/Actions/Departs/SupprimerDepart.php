<?php

namespace App\Actions\Departs;

use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\Reservation;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Suppression d'un départ.
 * Les « paniers abandonnés » (réservations expirées ou annulées, sans aucun paiement ni billet) sont supprimés avec lui :
 * ce sont eux qui bloquaient la suppression. Tout ce qui touche à l'argent est gardé : un départ avec une réservation
 * en cours, un paiement (même refusé) ou un billet n'est jamais supprimé — on l'annule (statut « Annulé ») à la place.
 */
class SupprimerDepart
{
    /** Raison qui empêche la suppression, ou null si elle est possible. */
    public function motifRefus(Depart $depart): ?string
    {
        $resas = Reservation::where('depart_id', $depart->id);
        $enCours = (clone $resas)->whereNotIn('statut', [ReservationStatus::Expiree->value, ReservationStatus::Annulee->value])->count();
        if ($enCours) {
            return $enCours.' réservation(s) payée(s) ou en cours : choisissez plutôt le statut « Annulé » (les passagers sont prévenus et remboursés selon la règle).';
        }
        $traces = (clone $resas)->where(fn ($q) => $q->whereHas('paiements')->orWhereHas('billets'))->count();
        if ($traces) {
            return $traces.' réservation(s) annulée(s) avec un paiement ou un billet (historique de l’argent à garder) : choisissez plutôt le statut « Annulé ».';
        }

        return null;
    }

    /** @return int nombre de paniers abandonnés supprimés avec le départ */
    public function handle(Depart $depart): int
    {
        return DB::transaction(function () use ($depart) {
            $d = Depart::whereKey($depart->getKey())->lockForUpdate()->firstOrFail();
            if ($motif = $this->motifRefus($d)) {
                throw new \RuntimeException($motif);
            }
            $paniers = Reservation::where('depart_id', $d->id)->whereIn('statut', [ReservationStatus::Expiree->value, ReservationStatus::Annulee->value])
                ->whereDoesntHave('paiements')->whereDoesntHave('billets')->delete();
            Audit::noter('depart.supprime', 'Départ supprimé : '.$d->nom.' ('.$d->evenement?->titre.')', $d, ['paniers_abandonnes' => $paniers]);
            $d->delete();   // ses arrêts partent avec lui ; l'itinéraire de la bibliothèque reste

            return $paniers;
        });
    }
}
