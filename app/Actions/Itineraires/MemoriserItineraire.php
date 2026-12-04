<?php

namespace App\Actions\Itineraires;

use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Itineraire;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enregistre le trajet d'un départ dans la bibliothèque d'itinéraires.
 * - Même commune, mêmes arrêts dans le même ordre, mêmes prix et mêmes points de rendez-vous = même itinéraire :
 *   le départ y est simplement rattaché (jamais de doublon).
 * - Sinon (prix changés, arrêt ajouté, ordre différent…) : une nouvelle variante est créée, l'ancienne reste intacte.
 * Les écarts d'horaire entre arrêts sont gardés mais ne créent pas de variante (l'heure change d'un événement à l'autre).
 */
class MemoriserItineraire
{
    public function depuisDepart(Depart $depart): ?Itineraire
    {
        $arrets = DepartZone::with('zone')->where('depart_id', $depart->id)->orderBy('ordre')->orderBy('id')->get()
            ->filter(fn (DepartZone $t) => $t->zone)->values();
        if ($arrets->isEmpty()) {
            return null;
        }
        $premiere = self::minutes($arrets->first()->heure_ramassage);
        $lignes = $arrets->map(function (DepartZone $t) use ($premiere) {
            $m = self::minutes($t->heure_ramassage);

            return [
                'zone_id' => $t->zone_id, 'prix' => (int) $t->prix, 'point_rdv' => $t->point_rdv,
                'decalage_min' => $premiere !== null && $m !== null ? ($m - $premiere + 1440) % 1440 : null,
                'principal' => (bool) $t->principal, 'lat' => $t->lat, 'lng' => $t->lng,
            ];
        });

        return DB::transaction(function () use ($depart, $lignes) {
            $itineraire = $this->enregistrer($depart->commune_depart, $lignes);
            if ($depart->itineraire_id !== $itineraire->id) {
                $depart->forceFill(['itineraire_id' => $itineraire->id])->saveQuietly();
            }
            $itineraire->forceFill([
                'utilisations' => Depart::where('itineraire_id', $itineraire->id)->count(),
                'dernier_usage_at' => now(),
            ])->save();

            return $itineraire;
        });
    }

    /**
     * Itinéraire correspondant à ces arrêts : l'existant s'il est identique, sinon une nouvelle variante.
     *
     * @param  Collection<int, array{zone_id: int, prix: int, point_rdv?: ?string, decalage_min?: ?int, principal?: bool, lat?: mixed, lng?: mixed}>  $lignes
     */
    public function enregistrer(?string $commune, Collection $lignes): Itineraire
    {
        $lignes = $lignes->values();
        $empreinte = self::empreinte($commune, $lignes->map(fn ($l) => [$l['zone_id'], (int) $l['prix'], $l['point_rdv'] ?? null]));

        return DB::transaction(function () use ($commune, $lignes, $empreinte) {
            if ($existant = Itineraire::where('empreinte', $empreinte)->lockForUpdate()->first()) {
                return $existant;
            }
            $zones = \App\Models\Zone::whereIn('id', $lignes->pluck('zone_id'))->pluck('nom', 'id');
            $itineraire = Itineraire::create([
                'nom' => $this->nom($commune, $lignes->map(fn ($l) => ['nom' => $zones[$l['zone_id']] ?? '?', 'prix' => (int) $l['prix']])),
                'commune_depart' => filled($commune) ? Str::limit(trim((string) $commune), 80, '') : null,
                'empreinte' => $empreinte,
                'actif' => true,
            ]);
            foreach ($lignes as $i => $l) {
                $itineraire->arrets()->create([
                    'zone_id' => $l['zone_id'],
                    'ordre' => $i,
                    'prix' => (int) $l['prix'],
                    'point_rdv' => $l['point_rdv'] ?? null,
                    'decalage_min' => $l['decalage_min'] ?? null,
                    'principal' => (bool) ($l['principal'] ?? $i === 0),
                    'lat' => $l['lat'] ?? null,
                    'lng' => $l['lng'] ?? null,
                ]);
            }

            return $itineraire;
        });
    }

    /** @param  Collection<int, array{0: int, 1: int, 2: ?string}>  $arrets  [zone_id, prix, point de rendez-vous] dans l'ordre */
    public static function empreinte(?string $commune, Collection $arrets): string
    {
        $n = fn (?string $s) => Str::of((string) $s)->ascii()->lower()->squish()->toString();

        return sha1(json_encode([$n($commune), $arrets->map(fn ($a) => [(int) $a[0], (int) $a[1], $n($a[2] ?? null)])->values()->all()]));
    }

    /** Minutes depuis minuit d'une heure « 18:30 » (null si absente). */
    public static function minutes($heure): ?int
    {
        if (blank($heure)) {
            return null;
        }
        $h = Carbon::parse((string) $heure);

        return $h->hour * 60 + $h->minute;
    }

    /** « Abobo : Zoo → Agripac », puis la fourchette de prix ou un numéro de variante si le nom existe déjà. */
    /** Nom d'un itinéraire existant après modification de ses arrêts (son propre nom ne compte pas comme doublon). */
    public function nomPour(?string $commune, Collection $arrets, int $ignorer): string
    {
        $this->ignorer = $ignorer;
        try {
            return $this->nom($commune, $arrets);
        } finally {
            $this->ignorer = null;
        }
    }

    private ?int $ignorer = null;

    /** @param  Collection<int, array{nom: string, prix: int}>  $arrets */
    private function nom(?string $commune, Collection $arrets): string
    {
        $premier = $arrets->first()['nom'];
        $dernier = $arrets->last()['nom'];
        $trajet = $arrets->count() > 1 ? $premier.' → '.$dernier : $premier;
        $base = filled($commune) && Str::lower(trim($commune)) !== Str::lower($premier) ? trim($commune).' : '.$trajet : $trajet;
        $base = Str::limit($base, 110, '…');

        if (! Itineraire::where('nom', $base)->when($this->ignorer, fn ($q) => $q->whereKeyNot($this->ignorer))->exists()) {
            return $base;
        }
        $prix = $arrets->pluck('prix')->map(fn ($p) => (int) $p);
        $f = fn (int $v) => number_format($v, 0, ',', ' ');
        $avecPrix = $base.' · '.($prix->min() === $prix->max() ? $f($prix->min()) : $f($prix->min()).'–'.$f($prix->max())).' F';
        if (! Itineraire::where('nom', $avecPrix)->when($this->ignorer, fn ($q) => $q->whereKeyNot($this->ignorer))->exists()) {
            return $avecPrix;
        }
        $n = 2;
        while (Itineraire::where('nom', $base.' (variante '.$n.')')->when($this->ignorer, fn ($q) => $q->whereKeyNot($this->ignorer))->exists()) {
            $n++;
        }

        return $base.' (variante '.$n.')';
    }
}
