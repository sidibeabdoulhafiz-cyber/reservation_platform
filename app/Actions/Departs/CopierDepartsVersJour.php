<?php

namespace App\Actions\Departs;

use App\Models\Depart;
use App\Models\Evenement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Événement sur plusieurs jours : recopie les départs d'un jour (véhicule, itinéraire, arrêts, prix, heures)
 * sur un autre jour, décalés du bon nombre de jours. Les nouveaux départs sont vides (aucune place réservée).
 * Les départs d'origine et leurs réservations ne sont pas touchés. Un départ déjà présent le jour cible
 * (même itinéraire, même véhicule, même heure) n'est pas recopié une deuxième fois.
 */
class CopierDepartsVersJour
{
    /** @return int nombre de départs créés */
    public function handle(Evenement $evenement, string $jourSource, string $jourCible): int
    {
        $source = Carbon::parse($jourSource)->startOfDay();
        $cible = Carbon::parse($jourCible)->startOfDay();
        $decalage = (int) $source->diffInDays($cible, false);
        if ($decalage === 0) {
            return 0;
        }

        $departs = $evenement->departs()->with('tarifs')->where('statut', '!=', 'annule')->get()
            ->filter(fn (Depart $d) => self::jourDuDepart($evenement, $d) === $source->toDateString());

        return DB::transaction(function () use ($departs, $decalage) {
            $crees = 0;
            foreach ($departs as $d) {
                $quand = $d->depart_at->copy()->addDays($decalage);
                $existe = Depart::where('evenement_id', $d->evenement_id)->where('depart_at', $quand)
                    ->where('itineraire_id', $d->itineraire_id)->where('vehicule_id', $d->vehicule_id)->exists();
                if ($existe) {
                    continue;
                }

                $copie = $d->replicate(['places_reservees', 'seuil_evalue_at', 'annule_at', 'parti_at', 'arrive_at', 'tarifs_count']);
                $copie->depart_at = $quand;
                $copie->retour_at = $d->retour_at?->copy()->addDays($decalage);
                $copie->places_reservees = 0;
                $copie->statut = $d->statut === 'ferme' ? 'ferme' : 'ouvert';
                $copie->save();

                foreach ($d->tarifs as $t) {
                    $copie->tarifs()->create($t->only(['zone_id', 'ordre', 'principal', 'prix', 'point_rdv', 'heure_ramassage', 'actif', 'lat', 'lng']));
                }
                $crees++;
            }

            return $crees;
        });
    }

    /** Jour de l'événement que dessert un départ : le premier jour à partir de sa date (un car de la veille au soir va au jour suivant). */
    public static function jourDuDepart(Evenement $evenement, Depart $depart): string
    {
        $jours = $evenement->joursListe();
        $date = $depart->depart_at->copy()->startOfDay();

        return ($jours->first(fn ($j) => $j->gte($date)) ?? $jours->last())->toDateString();
    }
}
