<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Models\Reservation;
use App\Models\Setting;

/** Règles du paiement à la montée (« payer le jour J »), réglables dans l'administration. */
final class PaiementJourJ
{
    public static function actif(): bool
    {
        return (string) Setting::get('jour_j_actif', '1') === '1';
    }

    /** Places qu'un même client peut réserver sans payer sur un départ (évite qu'un car soit bloqué par une seule personne). */
    public static function placesMax(): int
    {
        return max(1, (int) Setting::get('jour_j_places_max', 10));
    }

    /** Les places à payer le jour J comptent-elles pour maintenir le départ ? */
    public static function compteDansSeuil(): bool
    {
        return (string) Setting::get('jour_j_compte_seuil', '1') === '1';
    }

    /** Null si le client peut choisir le jour J, sinon la raison. */
    public static function refus(Reservation $r): ?string
    {
        $depart = $r->depart;

        return match (true) {
            ! self::actif(), $r->type !== ReservationType::Transport, ! $depart => 'Le paiement le jour J n’est pas proposé pour cette réservation.',
            $r->statut !== ReservationStatus::APayer || $r->jour_j_at !== null => 'Cette réservation n’attend plus ce choix.',
            $r->expire_at !== null && $r->expire_at->isPast() => 'Le délai est dépassé : réservez à nouveau.',
            $depart->statut !== 'ouvert' || $depart->depart_at->isPast() => 'Ce départ n’accepte plus de réservation.',
            $r->renfort_at !== null => 'Un véhicule supplémentaire est réservé pour votre groupe : le paiement se fait maintenant.',
            self::placesPrises($r) + (int) $r->quantite > self::placesMax() => 'Le paiement le jour J est limité à '.self::placesMax().' places par personne et par départ. Payez maintenant pour garder ces places.',
            default => null,
        };
    }

    private static function placesPrises(Reservation $r): int
    {
        return (int) Reservation::where('user_id', $r->user_id)->where('depart_id', $r->depart_id)->whereKeyNot($r->getKey())
            ->whereNotNull('jour_j_at')->where('statut', ReservationStatus::APayer->value)->sum('quantite');
    }
}
