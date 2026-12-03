<?php

namespace App\Actions\Evenements;

use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Evenement;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée les départs (une zone de ramassage = une commune = un départ) et leurs arrêts à partir d'un document lu.
 * Sécurités : les départs sont créés FERMÉS (invisibles des clients) pour être vérifiés avant ouverture ;
 * un départ déjà présent pour la même commune n'est jamais recréé (on peut relancer l'import sans doublon).
 */
class ImporterDeparts
{
    /**
     * @param  array{titre: ?string, date: ?string, lieu: ?string, description?: ?string, zones: list<array{commune: string, arrets: list<string>}>}  $doc
     * @param  array{prix: int, avance_min: int, intervalle_min: int, retour_apres_h: ?int, vehicule_id: ?int, places: int}  $reglages
     * @return array{evenement: Evenement, crees: int, ignores: int}
     */
    public function handle(array $doc, ?Evenement $evenement, array $reglages): array
    {
        return DB::transaction(function () use ($doc, $evenement, $reglages) {
            $evenement ??= $this->trouverOuCreer($doc);
            $debut = $evenement->debut_at ?? ($doc['date'] ? Carbon::parse($doc['date']) : now()->addWeek()->setTime(18, 0));
            $vehicule = $reglages['vehicule_id'] ? Vehicule::find($reglages['vehicule_id']) : null;
            $crees = 0;
            $ignores = 0;

            foreach ($doc['zones'] as $zone) {
                $commune = Str::limit(trim($zone['commune']), 80, '');
                if ($commune === '' || ! $zone['arrets']) {
                    continue;
                }
                if ($evenement->departs()->where('commune_depart', $commune)->exists()) {
                    $ignores++;

                    continue;
                }

                $departAt = $debut->copy()->subMinutes(max(0, (int) $reglages['avance_min']));
                $depart = Depart::create([
                    'evenement_id' => $evenement->id,
                    'commune_depart' => $commune,
                    'vehicule_id' => $vehicule?->id,
                    'depart_at' => $departAt,
                    'retour_at' => $reglages['retour_apres_h'] ? $debut->copy()->addHours((int) $reglages['retour_apres_h']) : null,
                    'places_total' => max(1, (int) ($vehicule?->capacite ?: $reglages['places'])),
                    'places_reservees' => 0,
                    'max_par_commande' => 8,
                    'statut' => 'ferme',
                ]);

                foreach (array_values($zone['arrets']) as $i => $nom) {
                    $nomArret = Str::limit($nom, 80, '');
                    $z = Zone::query()->where('nom', $nomArret)->first()
                        ?? Zone::create(['nom' => $nomArret, 'prix_defaut' => (int) $reglages['prix'], 'actif' => true]);
                    DepartZone::create([
                        'depart_id' => $depart->id,
                        'zone_id' => $z->id,
                        'ordre' => $i,
                        'principal' => $i === 0,
                        'prix' => (int) ($z->prix_defaut ?: $reglages['prix']),
                        'point_rdv' => $nom !== $nomArret ? $nom : null,
                        'heure_ramassage' => $departAt->copy()->addMinutes($i * max(0, (int) $reglages['intervalle_min']))->format('H:i'),
                        'actif' => true,
                    ]);
                }
                $crees++;
            }

            Audit::noter('evenement.import_departs', "Import de {$crees} départ(s) pour « {$evenement->titre} »", $evenement, ['crees' => $crees, 'ignores' => $ignores]);

            return ['evenement' => $evenement, 'crees' => $crees, 'ignores' => $ignores];
        });
    }

    /** Événement existant (même jour, titre proche) ou nouveau brouillon. */
    private function trouverOuCreer(array $doc): Evenement
    {
        $date = $doc['date'] ? Carbon::parse($doc['date']) : null;
        $titre = trim((string) ($doc['titre'] ?? '')) ?: 'Événement importé';
        $cle = Str::lower(Str::ascii($titre));

        $existant = Evenement::query()
            ->when($date, fn ($q) => $q->whereDate('debut_at', $date->toDateString()))
            ->get()
            ->first(fn (Evenement $e) => str_contains(Str::lower(Str::ascii($e->titre)), $cle) || str_contains($cle, Str::lower(Str::ascii($e->titre))));
        if ($existant) {
            return $existant;
        }

        $slug = Str::slug($titre) ?: 'evenement';
        $base = $slug;
        $n = 2;
        while (Evenement::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return Evenement::create([
            'titre' => Str::limit($titre, 150, ''),
            'slug' => $slug,
            'lieu' => $doc['lieu'] ?: 'À préciser',
            'ville' => 'Abidjan',
            'description' => $doc['description'] ?? null,
            'debut_at' => $date ?? now()->addWeek()->setTime(18, 0),
            'statut' => 'brouillon',
        ]);
    }
}
