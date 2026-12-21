<?php

namespace App\Actions\Itineraires;

use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Itineraire;
use App\Models\ItineraireArret;
use App\Models\Vehicule;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Crée, pour un événement, un départ identique à un itinéraire de la bibliothèque (arrêts, prix, écarts d'horaire). */
class CreerDepartDepuisItineraire
{
    /**
     * @param  array{depart_at: Carbon, retour_at?: ?Carbon, retour_apres_min?: ?int, vehicule_id?: ?int, places?: ?int, statut?: string, max_par_commande?: int, intervalle_min?: int}  $r
     */
    public function handle(Itineraire $itineraire, Evenement $evenement, array $r): Depart
    {
        return DB::transaction(function () use ($itineraire, $evenement, $r) {
            $vehicule = ! empty($r['vehicule_id']) ? Vehicule::find($r['vehicule_id']) : null;
            $departAt = $r['depart_at']->copy();
            $depart = Depart::create([
                'evenement_id' => $evenement->id,
                'itineraire_id' => $itineraire->id,
                'commune_depart' => $itineraire->commune_depart,
                'vehicule_id' => $vehicule?->id,
                'depart_at' => $departAt,
                'retour_at' => $r['retour_at'] ?? null,
                'retour_apres_min' => $r['retour_apres_min'] ?? null,
                'places_total' => max(1, (int) ($r['places'] ?? null ?: $vehicule?->capacite ?: 30)),
                'places_reservees' => 0,
                'max_par_commande' => (int) ($r['max_par_commande'] ?? 10),
                'statut' => in_array($r['statut'] ?? 'ouvert', ['ouvert', 'ferme'], true) ? $r['statut'] ?? 'ouvert' : 'ferme',
            ]);

            $intervalle = max(0, (int) ($r['intervalle_min'] ?? 10));
            $itineraire->arrets()->with('zone')->get()->values()->each(function (ItineraireArret $a, int $i) use ($depart, $departAt, $intervalle) {
                $depart->tarifs()->create([
                    'zone_id' => $a->zone_id,
                    'ordre' => $i,
                    'principal' => $a->principal,
                    'prix' => $a->prix,
                    'point_rdv' => $a->point_rdv,
                    'heure_ramassage' => $departAt->copy()->addMinutes($a->decalage_min ?? $i * $intervalle)->format('H:i'),
                    'lat' => $a->lat,
                    'lng' => $a->lng,
                    'actif' => true,
                ]);
            });

            $itineraire->forceFill([
                'utilisations' => Depart::where('itineraire_id', $itineraire->id)->count(),
                'dernier_usage_at' => now(),
            ])->save();
            Audit::noter('depart.depuis_itineraire', 'Départ « '.$depart->nom.' » créé depuis l’itinéraire « '.$itineraire->nom.' » pour « '.$evenement->titre.' »', $depart, ['itineraire_id' => $itineraire->id]);

            return $depart;
        });
    }

    /**
     * Lignes d'arrêts prêtes pour le formulaire d'un départ (champ « tarifs »), heures calculées depuis l'heure du 1er arrêt.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function lignesFormulaire(Itineraire $itineraire, ?string $heureDepart, int $intervalle = 10): array
    {
        $base = filled($heureDepart) ? Carbon::createFromFormat('H:i', substr((string) $heureDepart, 0, 5)) : null;
        $lignes = [];
        foreach ($itineraire->arrets()->get()->values() as $i => $a) {
            $lignes[(string) \Illuminate\Support\Str::uuid()] = [
                'zone_id' => $a->zone_id,
                'prix' => $a->prix,
                'heure_ramassage' => $base?->copy()->addMinutes($a->decalage_min ?? $i * $intervalle)->format('H:i'),
                'point_rdv' => $a->point_rdv,
                'gps' => $a->lat !== null && $a->lng !== null ? rtrim(rtrim((string) $a->lat, '0'), '.').', '.rtrim(rtrim((string) $a->lng, '0'), '.') : null,
                'lat' => $a->lat,
                'lng' => $a->lng,
                'principal' => $a->principal,
                'actif' => true,
            ];
        }

        return $lignes;
    }
}
