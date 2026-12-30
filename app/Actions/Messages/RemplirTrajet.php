<?php

namespace App\Actions\Messages;

use App\Actions\Evenements\ImporterDeparts;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Message;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\Audit;
use App\Support\DemandeTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Remplit un événement avec le trajet de la demande : départ, arrêts, heures, retour, places.
 * Le départ est créé FERMÉ (invisible des clients) : l'équipe met les prix, vérifie, puis l'ouvre.
 */
class RemplirTrajet
{
    /** Reconnues dans un texte libre, en plus des arrêts déjà enregistrés. */
    private const COMMUNES = ['Abobo', 'Adjamé', 'Anyama', 'Attécoubé', 'Bassam', 'Bingerville', 'Cocody', 'Koumassi', 'Marcory', 'Plateau', 'Port-Bouët', 'Songon', 'Treichville', 'Yopougon'];

    /** Minutes entre l'heure de départ et le début, puis entre deux arrêts : mêmes valeurs que le reste du site. */
    private const AVANCE = 120;

    private const INTERVALLE = 10;

    public function __construct(private ImporterDeparts $import) {}

    public function handle(Message $m, Evenement $evenement): ?Depart
    {
        $arrets = $this->arrets($m);
        if ($arrets === [] || $evenement->departs()->exists()) {
            return null;
        }

        return DB::transaction(function () use ($m, $evenement, $arrets) {
            $departAt = self::departAt($m) ?? self::debutAt($m)->subMinutes(self::AVANCE);
            $retourAt = self::retourAt($m, $departAt);
            $capacite = (int) Vehicule::where('actif', true)->max('capacite') ?: 50;

            $depart = Depart::create([
                'evenement_id' => $evenement->id,
                'depart_at' => $departAt,
                'retour_at' => $retourAt,
                'retour_apres_min' => $retourAt || $m->type_trajet === 'aller_simple' || $m->date_retour ? null : 30,
                'places_total' => max(1, min((int) ($m->participants ?: 30), $capacite)),
                'places_reservees' => 0,
                'max_par_commande' => 10,
                'statut' => 'ferme',
            ]);

            $prises = [];
            foreach ($arrets as $a) {
                [$zone, $rdv] = $this->zone($a['lieu'], $prises);
                if (! $zone) {
                    continue;   // exactement le même arrêt deux fois
                }
                $prises[] = $zone->id;
                $depart->tarifs()->create([
                    'zone_id' => $zone->id,
                    'ordre' => count($prises) - 1,
                    'principal' => count($prises) === 1,
                    'prix' => (int) $zone->prix_defaut,
                    'point_rdv' => $rdv,
                    'heure_ramassage' => $a['heure'] ?: null,
                    'actif' => true,
                ]);
                if (count($prises) === 1) {
                    $depart->update(['commune_depart' => $zone->nom]);
                }
            }
            Audit::noter('evenement.trajet_demande', 'Trajet de la demande de '.$m->nom.' repris dans « '.$evenement->titre.' »', $evenement, ['message_id' => $m->id, 'arrets' => count($prises)]);

            return $depart;
        });
    }

    /** Heure voulue sur place ; sinon 2 h après le départ (et 1 h après le dernier arrêt) ; sinon 20h00. */
    public static function debutAt(Message $m): Carbon
    {
        $jour = ($m->date_evenement ?? now()->addDays(30))->copy();
        $depart = self::departAt($m);
        if ($m->heure_arrivee) {
            $debut = $jour->setTimeFromTimeString($m->heure_arrivee);

            return $depart && $debut->lt($depart) ? $debut->addDay() : $debut;
        }
        if (! $depart) {
            return $jour->setTime(20, 0);
        }
        $dernier = collect(DemandeTransport::arrets($m->points_ramassage))->pluck('heure')->filter()->last();
        $dernier = $dernier ? $depart->copy()->setTimeFromTimeString($dernier) : $depart->copy();
        if ($dernier->lt($depart)) {
            $dernier->addDay();
        }

        return $depart->copy()->addMinutes(self::AVANCE)->max($dernier->addHour());
    }

    private static function departAt(Message $m): ?Carbon
    {
        return $m->date_evenement && $m->heure_depart ? $m->date_evenement->copy()->setTimeFromTimeString($m->heure_depart) : null;
    }

    private static function retourAt(Message $m, Carbon $departAt): ?Carbon
    {
        if ($m->type_trajet === 'aller_simple' || ! $m->heure_retour || ! ($jour = $m->date_retour ?? $m->date_evenement)) {
            return null;
        }
        $retour = $jour->copy()->setTimeFromTimeString($m->heure_retour);

        return $retour->gt($departAt) ? $retour : null;
    }

    /** @return list<array{lieu: string, heure: ?string}> */
    private function arrets(Message $m): array
    {
        if (! $m->cotatrans_gere) {
            return collect(DemandeTransport::arrets($m->points_ramassage))
                ->map(fn (array $a, int $i) => ['lieu' => $a['lieu'], 'heure' => ($i === 0 ? $m->heure_depart : $a['heure']) ?: null])->all();
        }

        // Le client laisse CotaTrans gérer : première proposition avec les quartiers reconnus. Pas d'heure inventée sans l'heure d'arrivée.
        $base = $m->heure_arrivee ? self::debutAt($m)->subMinutes(self::AVANCE) : null;

        return collect(self::quartiersReconnus((string) $m->quartiers))
            ->map(fn (string $nom, int $i) => ['lieu' => $nom, 'heure' => $base?->copy()->addMinutes(min($i * self::INTERVALLE, self::AVANCE - self::INTERVALLE))->format('H:i')])->all();
    }

    /** Quartiers connus cités dans le texte, dans l'ordre du texte. « Cocody Angré » passe avant « Cocody ». @return list<string> */
    public static function quartiersReconnus(string $texte): array
    {
        $reste = ' '.ImporterDeparts::cle($texte).' ';
        $trouves = [];
        foreach (self::connus() as $cle => $nom) {
            $pos = strpos($reste, " $cle ");
            if ($pos !== false) {
                $trouves[$pos] = $nom;
                $reste = str_replace(" $cle ", ' '.str_repeat('#', strlen($cle)).' ', $reste);
            }
        }
        ksort($trouves);

        return array_values($trouves);
    }

    /** @return array<string, string> clé => nom, les plus longs d'abord */
    private static function connus(): array
    {
        return collect(self::COMMUNES)->merge(Zone::where('actif', true)->pluck('nom'))
            ->mapWithKeys(fn (string $n) => [ImporterDeparts::cle($n) => $n])
            ->filter(fn ($n, $cle) => strlen((string) $cle) >= 4)
            ->sortByDesc(fn ($n, $cle) => strlen((string) $cle))->all();
    }

    /**
     * « Cocody, pharmacie Saint-Jean » : arrêt Cocody, rendez-vous « pharmacie Saint-Jean ».
     * Deux points dans la même commune : le second garde son nom complet (un arrêt n'est là qu'une fois par départ).
     *
     * @param  list<int>  $prises
     * @return array{0: ?Zone, 1: ?string}
     */
    private function zone(string $lieu, array $prises): array
    {
        $cle = ImporterDeparts::cle($lieu);
        [$commune, $rdv] = [$lieu, null];
        if (! isset(self::connus()[$cle])) {
            if (preg_match('/^([^,;:(]{3,80}?)\s*[,;:(]\s*(.+?)\)?$/u', $lieu, $x)) {
                [$commune, $rdv] = [$x[1], $x[2]];
            } else {
                foreach (self::connus() as $c => $nom) {
                    if (str_starts_with($cle, "$c ")) {
                        $mots = count(preg_split('/[\s\-]+/u', $nom));
                        [$commune, $rdv] = [$nom, trim(implode(' ', array_slice(preg_split('/[\s\-]+/u', $lieu), $mots)))];
                        break;
                    }
                }
            }
        }
        foreach ([[$commune, $rdv], [$lieu, null]] as [$nom, $point]) {
            $zone = $this->import->zone($nom, null);
            if (! in_array($zone->id, $prises, true)) {
                if (! $zone->actif) {
                    $zone->update(['actif' => true]);   // sinon il manquerait dans la liste du formulaire
                }

                return [$zone, $point ? Str::limit($point, 120, '') : null];
            }
        }

        return [null, null];
    }
}
