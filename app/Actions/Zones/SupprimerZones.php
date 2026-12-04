<?php

namespace App\Actions\Zones;

use App\Actions\Itineraires\MemoriserItineraire;
use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Itineraire;
use App\Models\ItineraireArret;
use App\Models\Reservation;
use App\Models\Zone;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Supprime des zones (arrêts), par exemple les lignes absurdes laissées par un import.
 * - Une zone déjà vendue (réservations) n'est JAMAIS supprimée : elle est signalée (on peut la désactiver).
 * - Elle est retirée des départs où elle sert d'arrêt (ordre et point principal recalculés).
 * - Elle est retirée des itinéraires de la bibliothèque : un itinéraire vide est supprimé, un itinéraire devenu
 *   identique à un autre est fusionné avec lui (ses départs y sont rattachés), les autres gardent un nom à jour.
 *
 * @return array{supprimees: int, bloquees: list<string>, departs: int, itineraires: int}
 */
class SupprimerZones
{
    public function handle(Collection $zones): array
    {
        $bloquees = [];
        $supprimees = 0;
        $departs = collect();
        $itineraires = collect();

        DB::transaction(function () use ($zones, &$bloquees, &$supprimees, &$departs, &$itineraires) {
            foreach ($zones as $zone) {
                $zone = Zone::whereKey($zone->getKey())->lockForUpdate()->first();
                if (! $zone) {
                    continue;
                }
                if (Reservation::where('zone_id', $zone->id)->exists()) {
                    $bloquees[] = $zone->nom;

                    continue;
                }
                $departs = $departs->merge(DepartZone::where('zone_id', $zone->id)->pluck('depart_id'));
                $itineraires = $itineraires->merge(ItineraireArret::where('zone_id', $zone->id)->pluck('itineraire_id'));
                ItineraireArret::where('zone_id', $zone->id)->delete();
                DepartZone::where('zone_id', $zone->id)->delete();
                Audit::noter('zone.supprimee', 'Zone supprimée : '.$zone->nom, $zone);
                $zone->delete();
                $supprimees++;
            }

            $memo = app(MemoriserItineraire::class);
            foreach ($itineraires->unique() as $id) {
                $this->reparerItineraire($id, $memo);
            }
            foreach ($departs->unique() as $id) {
                $this->reparerDepart($id, $memo);
            }
        });

        return ['supprimees' => $supprimees, 'bloquees' => $bloquees, 'departs' => $departs->unique()->count(), 'itineraires' => $itineraires->unique()->count()];
    }

    private function reparerItineraire(int $id, MemoriserItineraire $memo): void
    {
        $i = Itineraire::find($id);
        if (! $i) {
            return;
        }
        $arrets = $i->arrets()->with('zone')->get()->values();
        if ($arrets->isEmpty()) {
            $i->delete();   // départs liés : itineraire_id remis à vide

            return;
        }
        $arrets->each(fn (ItineraireArret $a, int $k) => $a->forceFill(['ordre' => $k, 'principal' => $k === 0 ? true : $a->principal])->save());
        $empreinte = MemoriserItineraire::empreinte($i->commune_depart, $arrets->map(fn ($a) => [$a->zone_id, (int) $a->prix, $a->point_rdv]));
        $jumeau = Itineraire::where('empreinte', $empreinte)->whereKeyNot($i->id)->first();
        if ($jumeau) {
            Depart::where('itineraire_id', $i->id)->update(['itineraire_id' => $jumeau->id]);
            $i->delete();

            return;
        }
        $i->forceFill(['empreinte' => $empreinte, 'nom' => $memo->nomPour($i->commune_depart, $arrets->map(fn ($a) => ['nom' => $a->zone->nom, 'prix' => (int) $a->prix]), $i->id)])->save();
    }

    private function reparerDepart(int $id, MemoriserItineraire $memo): void
    {
        $d = Depart::find($id);
        if (! $d) {
            return;
        }
        $t = DepartZone::where('depart_id', $d->id)->orderBy('ordre')->orderBy('id')->get()->values();
        $aPrincipal = $t->contains('principal', true);
        $t->each(fn (DepartZone $x, int $k) => $x->forceFill(['ordre' => $k, 'principal' => $x->principal || (! $aPrincipal && $k === 0)])->saveQuietly());
        if ($t->isEmpty()) {
            $d->forceFill(['itineraire_id' => null])->saveQuietly();

            return;
        }
        $memo->depuisDepart($d);
    }
}
