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
                $crees += $this->copierUn($d, $decalage) ? 1 : 0;
            }

            return $crees;
        });
    }

    /**
     * Recopie un seul départ, décalé de $decalage jours (arrêts, prix et heures compris), vide de réservations.
     * Si la copie tombe après le dernier jour de l'événement, ce jour est ajouté à l'événement (le client pourra le choisir).
     */
    public function copierUn(Depart $d, int $decalage): ?Depart
    {
        $quand = $d->depart_at->copy()->addDays($decalage);
        if ($decalage === 0 || Depart::where('evenement_id', $d->evenement_id)->where('depart_at', $quand)
            ->where('itineraire_id', $d->itineraire_id)->where('vehicule_id', $d->vehicule_id)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($d, $decalage, $quand) {
            $d->loadMissing('tarifs');
            $copie = $d->replicate(['places_reservees', 'seuil_evalue_at', 'annule_at', 'parti_at', 'arrive_at', 'tarifs_count', 'renfort_de_id']);
            $copie->depart_at = $quand;
            $copie->retour_at = $d->retour_at?->copy()->addDays($decalage);
            $copie->places_reservees = 0;
            $copie->statut = $d->statut === 'ferme' ? 'ferme' : 'ouvert';
            $copie->save();

            foreach ($d->tarifs as $t) {
                $copie->tarifs()->create($t->only(['zone_id', 'ordre', 'principal', 'prix', 'point_rdv', 'heure_ramassage', 'actif', 'lat', 'lng']));
            }

            $evt = $d->evenement;
            if ($evt && $quand->copy()->startOfDay()->gt($evt->joursListe()->last())) {
                $evt->update(['jours' => $evt->joursListe()->push($quand->copy()->startOfDay())->map->toDateString()->values()->all()]);
            }

            return $copie;
        });
    }

    /** Bouton « Copier sur un autre jour » d'une ligne de départ (liste des départs et onglet de l'événement). */
    public static function actionLigne(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('copierUnJour')->label('Copier sur un autre jour')
            ->icon('heroicon-o-document-duplicate')->color('primary')
            ->modalHeading(fn (Depart $record) => 'Copier le départ '.$record->nom)
            ->modalDescription('Le départ est recopié à la même heure le jour choisi, avec ses arrêts, ses prix et ses heures de ramassage, sans aucune réservation. Le départ d’origine ne change pas. Si ce jour est après la fin de l’événement, il est ajouté à l’événement : les clients pourront le choisir.')
            ->schema([
                \Filament\Forms\Components\DatePicker::make('date')->label('Copier vers le')->required()
                    ->default(fn (Depart $record) => $record->depart_at->copy()->addDay()->toDateString())
                    ->helperText('Ex. départ du 25 → choisissez le 26.'),
            ])
            ->action(function (Depart $record, array $data) {
                $decalage = (int) $record->depart_at->copy()->startOfDay()->diffInDays(Carbon::parse($data['date'])->startOfDay(), false);
                $copie = app(self::class)->copierUn($record, $decalage);
                \Filament\Notifications\Notification::make()
                    ->title($copie ? 'Départ copié pour le '.\App\Models\Evenement::libelleJour($copie->depart_at) : 'Rien à copier')
                    ->body($copie ? 'Modifiez la copie si besoin (heure, véhicule, chauffeur).' : 'Choisissez un autre jour : ce départ existe déjà à cette date.')
                    ->color($copie ? 'success' : 'warning')->send();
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
