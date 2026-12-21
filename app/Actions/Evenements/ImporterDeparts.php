<?php

namespace App\Actions\Evenements;

use App\Actions\Itineraires\MemoriserItineraire;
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
            $vehicule = ! empty($reglages['vehicule_id']) ? Vehicule::find($reglages['vehicule_id']) : null;
            $prixDefaut = filled($reglages['prix'] ?? null) ? (int) $reglages['prix'] : null;
            $intervalle = max(0, (int) ($reglages['intervalle_min'] ?? 10));
            $crees = 0;
            $ignores = 0;
            $memoriser = app(MemoriserItineraire::class);

            foreach ($doc['zones'] as $zone) {
                $commune = Str::limit(trim($zone['commune']), 80, '');
                if ($commune === '' || ! $zone['arrets']) {
                    continue;
                }
                if ($evenement->departs()->where('commune_depart', $commune)->exists()) {
                    $ignores++;

                    continue;
                }

                // Arrêts lus dans le navigateur : {nom, prix, heure, rdv} ; texte simple : le nom seulement.
                $arrets = array_map(fn ($a) => is_array($a) ? $a + ['prix' => null, 'heure' => null, 'rdv' => null] : ['nom' => (string) $a, 'prix' => null, 'heure' => null, 'rdv' => null], array_values($zone['arrets']));

                // Heure du 1er arrêt lue dans le document, sinon « N minutes avant le début ».
                $departAt = filled($arrets[0]['heure'])
                    ? $debut->copy()->setTimeFromTimeString($arrets[0]['heure'])
                    : $debut->copy()->subMinutes(max(0, (int) ($reglages['avance_min'] ?? 120)));
                if ($departAt->gt($debut)) {
                    $departAt->subDay();   // ramassage la veille (ex. 23h pour un événement à 1h)
                }

                $depart = Depart::create([
                    'evenement_id' => $evenement->id,
                    'commune_depart' => $commune,
                    'vehicule_id' => $vehicule?->id,
                    'depart_at' => $departAt,
                    'retour_apres_min' => (int) ($reglages['retour_apres_min'] ?? 0),
                    'retour_at' => ! empty($reglages['retour_apres_h']) ? $debut->copy()->addHours((int) $reglages['retour_apres_h']) : null,
                    'places_total' => max(1, (int) ($vehicule?->capacite ?: ($reglages['places'] ?? 30))),
                    'places_reservees' => 0,
                    'max_par_commande' => 10,
                    'statut' => 'ferme',
                ]);

                $vus = [];
                foreach ($arrets as $i => $a) {
                    $z = $this->zone($a['nom'], $a['prix'] ?? $prixDefaut);
                    if (isset($vus[$z->id])) {
                        continue;   // un même arrêt deux fois dans un trajet : gardé une fois
                    }
                    $vus[$z->id] = true;
                    DepartZone::create([
                        'depart_id' => $depart->id,
                        'zone_id' => $z->id,
                        'ordre' => count($vus) - 1,
                        'principal' => count($vus) === 1,
                        'prix' => (int) ($a['prix'] ?? ($z->prix_defaut ?: $prixDefaut) ?? 0),
                        'point_rdv' => $a['rdv'] ?: (mb_strlen($a['nom']) > 80 ? $a['nom'] : null),
                        'heure_ramassage' => $a['heure'] ?: $departAt->copy()->addMinutes($i * $intervalle)->format('H:i'),
                        'actif' => true,
                    ]);
                }
                $memoriser->depuisDepart($depart);
                $crees++;
            }

            Audit::noter('evenement.import_departs', "Import de {$crees} départ(s) pour « {$evenement->titre} »", $evenement, ['crees' => $crees, 'ignores' => $ignores]);

            return ['evenement' => $evenement, 'crees' => $crees, 'ignores' => $ignores];
        });
    }

    /** Arrêt existant (même nom, sans tenir compte des accents, majuscules et espaces) ou nouvel arrêt avec son prix. */
    public function zone(string $nom, ?int $prix): Zone
    {
        $nom = Str::limit(Str::squish($nom), 80, '');
        $cle = self::cle($nom);
        $this->index ??= Zone::query()->get(['id', 'nom'])->mapWithKeys(fn (Zone $z) => [self::cle($z->nom) => $z->id])->all();
        if (isset($this->index[$cle]) && ($z = Zone::find($this->index[$cle]))) {
            return $z;
        }
        $z = Zone::create(['nom' => $nom, 'prix_defaut' => (int) ($prix ?? 0), 'ordre' => (int) Zone::max('ordre') + 1, 'actif' => true]);
        $this->index[$cle] = $z->id;

        return $z;
    }

    /** @var array<string, int>|null */
    private ?array $index = null;

    public static function cle(string $nom): string
    {
        return Str::of($nom)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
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
