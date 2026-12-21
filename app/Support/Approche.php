<?php

namespace App\Support;

use App\Models\Depart;
use App\Models\DepartZone;
use Illuminate\Support\Collection;

/**
 * Distance et temps entre le car et chaque arrêt. Même calcul pour la page « Mon trajet » et les notifications.
 * Estimation : ligne droite × 1,4 (détours), 22 km/h en ville, 2 min par arrêt à faire avant. Pas de service payant.
 */
final class Approche
{
    public const SUR_PLACE_KM = 0.15;

    private const PARTI_KM = 0.35;

    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $h = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * 6371 * asin(min(1, sqrt($h)));
    }

    /**
     * @param  Collection|null  $zonesAttendues  arrêts où des passagers attendent encore : les autres ne ralentissent pas le car
     * @return ?array{etat: string, km: float, minutes: int, avant: int} etat : approche, sur_place ou passe
     */
    public static function pour(Depart $d, DepartZone $arret, ?Collection $zonesAttendues = null): ?array
    {
        $car = $d->positionRecente();
        if (! $car || $arret->lat === null || $arret->lng === null) {
            return null;
        }
        $direct = self::km($car['lat'], $car['lng'], (float) $arret->lat, (float) $arret->lng);
        if ($arret->car_passe_at) {
            return ['etat' => $direct < self::PARTI_KM ? 'sur_place' : 'passe', 'km' => round($direct, 2), 'minutes' => 0, 'avant' => 0];
        }
        if ($direct < self::SUR_PLACE_KM) {
            return ['etat' => 'sur_place', 'km' => round($direct, 2), 'minutes' => 0, 'avant' => 0];
        }

        // Le car passe d'abord par les arrêts précédents où il est encore attendu.
        $etapes = $d->tarifs->takeUntil(fn (DepartZone $t) => $t->is($arret))
            ->filter(fn (DepartZone $t) => $t->actif && $t->lat !== null && $t->lng !== null && ! $t->car_passe_at
                && ($zonesAttendues === null || $zonesAttendues->contains($t->zone_id)));
        $km = 0.0;
        [$lat, $lng] = [$car['lat'], $car['lng']];
        foreach ([...$etapes, $arret] as $t) {
            $km += self::km($lat, $lng, (float) $t->lat, (float) $t->lng);
            [$lat, $lng] = [(float) $t->lat, (float) $t->lng];
        }

        return ['etat' => 'approche', 'km' => round($km, 2), 'minutes' => max(1, (int) round($km * 1.4 / 22 * 60)) + 2 * $etapes->count(), 'avant' => $etapes->count()];
    }

    /** Arrêts où au moins un passager n'est pas encore monté. */
    public static function zonesAttendues(Depart $d): Collection
    {
        return $d->reservations()->attendues()->dansLeVehicule()
            ->whereDoesntHave('billets', fn ($q) => $q->whereNotNull('aller_scanne_at'))->distinct()->pluck('zone_id');
    }

    public static function distance(float $km): string
    {
        return $km < 1 ? max(10, (int) round($km * 100) * 10).' m' : number_format($km, 1, ',', '').' km';
    }
}
