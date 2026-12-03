<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Nom du lieu le plus proche d'une position (rue, quartier, commune) grâce à Nominatim (OpenStreetMap, gratuit).
 * Règles d'usage de Nominatim respectées : identification de l'application, résultats mis en cache, appels limités.
 * Documentation : https://nominatim.org/release-docs/latest/api/Reverse/
 */
final class Repere
{
    public static function pres(float $lat, float $lng): ?string
    {
        if (! config('cotatrans.reperes_osm', true)) {
            return null;
        }
        // Arrondi à ~100 m : positions voisines = même résultat en cache (moins d'appels, plus de discrétion).
        $cle = sprintf('repere:%.3f:%.3f', $lat, $lng);

        return Cache::remember($cle, now()->addDay(), function () use ($lat, $lng) {
            // Au plus 1 appel par seconde pour tout le site (règle Nominatim).
            if (! Cache::add('repere:verrou', 1, 1)) {
                return null;
            }
            try {
                $r = Http::withHeaders(['User-Agent' => 'CotaTrans/1.0 ('.config('app.url').')'])
                    ->timeout(4)
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2', 'lat' => round($lat, 5), 'lon' => round($lng, 5), 'zoom' => 17, 'accept-language' => 'fr',
                    ]);
                if (! $r->successful()) {
                    return null;
                }
                $a = (array) $r->json('address', []);
                $morceaux = array_filter([
                    $r->json('name') ?: ($a['road'] ?? null),
                    $a['suburb'] ?? $a['neighbourhood'] ?? $a['quarter'] ?? null,
                    $a['city_district'] ?? $a['town'] ?? $a['city'] ?? null,
                ]);

                return $morceaux ? implode(', ', array_unique($morceaux)) : null;
            } catch (Throwable) {
                return null;
            }
        });
    }
}
