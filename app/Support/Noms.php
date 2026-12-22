<?php

namespace App\Support;

use App\Actions\Departs\CopierDepartsVersJour;
use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Str;

/** Comparaison des noms de passagers, pour éviter deux billets au même nom par erreur. */
final class Noms
{
    /** « Awa  KONÉ » et « koné awa » donnent la même clé. */
    public static function cle(?string $nom): string
    {
        $mots = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii((string) $nom)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($mots);

        return implode(' ', $mots);
    }

    /**
     * Noms qui ont déjà un billet (ou une réservation en cours) pris par ce client, pour le même événement et le même jour.
     *
     * @return array<string, Reservation> clé du nom => réservation
     */
    public static function dejaReserves(User $user, Evenement $evenement, string $type, ?string $jour): array
    {
        $noms = [];
        $user->reservations()->where('type', $type)
            ->whereIn('statut', [ReservationStatus::APayer->value, ReservationStatus::EnVerification->value, ReservationStatus::Payee->value])
            ->where('remboursement_a_faire', false)->whereNull('rembourse_at')
            // Pas encore expirée par la tâche planifiée, mais délai dépassé : elle ne compte plus.
            ->where(fn ($q) => $q->where('statut', '!=', ReservationStatus::APayer->value)->orWhereNotNull('jour_j_at')->orWhere('expire_at', '>', now()))
            // Double clic : la réservation créée il y a quelques secondes est renvoyée telle quelle (voir CreateReservation).
            ->where(fn ($q) => $q->where('statut', '!=', ReservationStatus::APayer->value)->orWhereNotNull('jour_j_at')->orWhere('created_at', '<', now()->subSeconds(20)))
            ->where(fn ($q) => $q->whereHas('depart', fn ($d) => $d->where('evenement_id', $evenement->id))
                ->orWhereHas('typeBillet', fn ($t) => $t->where('evenement_id', $evenement->id)))
            ->with(['depart', 'typeBillet', 'billets', 'user'])->oldest('id')->get()
            ->filter(function (Reservation $r) use ($evenement, $jour) {
                if (! $jour) {
                    return true;
                }
                $sien = $r->depart ? CopierDepartsVersJour::jourDuDepart($evenement, $r->depart) : $r->typeBillet?->jour?->toDateString();

                return $sien === null || $sien === $jour;   // un pass (sans jour) vaut pour tous les jours
            })
            ->each(function (Reservation $r) use (&$noms) {
                $actifs = $r->billets->where('statut', '!=', BilletStatus::Annule);
                foreach ($r->billets->isNotEmpty() ? $actifs->pluck('nom_passager') : $r->nomsPassagers() as $nom) {
                    $noms[self::cle($nom)] ??= $r;
                }
            });
        unset($noms['']);

        return $noms;
    }
}
