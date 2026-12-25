<?php

namespace App\Filament\Support;

use App\Actions\Departs\FusionnerDeparts;
use App\Models\Depart;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Fenêtre « Regrouper dans un seul car » : proposition du tableau de bord et sélection dans les listes de départs. */
final class FusionDeparts
{
    /** Proposition du tableau de bord : les départs arrivent dans l'argument « d ». */
    public static function proposition(): Action
    {
        return self::regler(Action::make('fusionner')->label('Voir et valider'), fn (array $arguments) => self::departs((array) ($arguments['d'] ?? [])));
    }

    public static function enMasse(): BulkAction
    {
        return self::regler(BulkAction::make('fusionnerDeparts')->label('Regrouper dans un seul car')->deselectRecordsAfterCompletion(),
            fn (Collection $records) => self::departs($records->pluck('id')->all()), 'records');
    }

    private static function departs(array $ids): Collection
    {
        return Depart::with(['evenement', 'vehicule', 'tarifs.zone'])->whereIn('id', array_map('intval', $ids))->orderBy('id')->get();
    }

    private static function regler(Action $action, \Closure $lire, string $source = 'arguments'): Action
    {
        // Filament donne les valeurs selon le nom des paramètres : une version par source.
        $avec = fn (\Closure $f) => $source === 'records'
            ? fn (Collection $records) => $f($lire($records))
            : fn (array $arguments) => $f($lire($arguments));
        $faire = fn (Collection $departs, array $data) => self::executer($departs, $data);

        return $action->icon('heroicon-o-arrows-pointing-in')->color('primary')
            ->visible(fn () => (bool) auth()->user()?->estAdmin())
            ->modalHeading('Regrouper dans un seul car')
            ->modalDescription($avec(fn (Collection $d) => app(FusionnerDeparts::class)->motifRefus($d)
                ?? $d->map(fn (Depart $x) => $x->nom.' ('.$x->places_reservees.')')->implode(' + ').' = '.$d->sum('places_reservees').' personnes. Personne n’est annulé ni remboursé, les billets QR restent valables. Les clients concernés reçoivent leur nouveau rendez-vous dès que vous validez. Les autres départs sont fermés : cette action ne peut pas être défaite.'))
            ->schema($avec(fn (Collection $d) => self::champs($d)))
            ->modalSubmitActionLabel('Valider et prévenir les clients')
            ->modalSubmitAction($source === 'records'
                ? fn ($action, Collection $records) => app(FusionnerDeparts::class)->motifRefus($lire($records)) ? $action->hidden() : $action
                : fn ($action, array $arguments) => app(FusionnerDeparts::class)->motifRefus($lire($arguments)) ? $action->hidden() : $action)
            ->action($source === 'records'
                ? fn (Collection $records, array $data) => $faire($lire($records), $data)
                : fn (array $arguments, array $data) => $faire($lire($arguments), $data));
    }

    private static function champs(Collection $departs): array
    {
        $fusion = app(FusionnerDeparts::class);
        if ($fusion->motifRefus($departs)) {
            return [];
        }
        $vehicules = $fusion->vehiculesPossibles($departs);
        $evenement = $departs->first()->evenement;

        return [
            Select::make('cible')->label('Véhicule gardé')->required()->selectablePlaceholder(false)->default($vehicules->first()->id)
                ->options($vehicules->mapWithKeys(fn (Depart $d) => [$d->id => ($d->vehicule?->nom ?? 'Véhicule à affecter').' · '.$d->places_total.' places (départ '.$d->nom.')'])->all())
                ->helperText('Son conducteur, son contrôleur et son heure de retour sont gardés pour tout le monde.'),
            ...$fusion->arrets($departs)->map(fn (array $a) => Grid::make(['default' => 1, 'sm' => 2])->schema([
                TimePicker::make('heure_'.$a['zone_id'])->label($a['nom'].' ('.$a['personnes'].' pers.) : heure de passage')->seconds(false)->required()->default($a['heure']),
                TextInput::make('point_'.$a['zone_id'])->label('Point de rendez-vous')->maxLength(120)->default($a['point_rdv']),
            ]))->all(),
            \Filament\Schemas\Components\Text::make('Vérifiez les heures : ce sont des propositions, sans calcul de circulation. Le car passe dans l’ordre des heures.'
                .($evenement?->debut_at ? ' Début de l’événement : '.$evenement->debut_at->format('H\hi').'.' : '').' Les arrêts sans client sont désactivés.'),
        ];
    }

    private static function executer(Collection $departs, array $data): void
    {
        $arrets = [];
        foreach ($data as $cle => $valeur) {
            if (preg_match('/^heure_(\d+)$/', $cle, $m)) {
                $arrets[(int) $m[1]] = ['heure' => \Illuminate\Support\Carbon::parse($valeur)->format('H:i'), 'point_rdv' => $data['point_'.$m[1]] ?? null];
            }
        }
        try {
            $d = app(FusionnerDeparts::class)->handle($departs->pluck('id')->all(), (int) ($data['cible'] ?? 0), $arrets, auth()->user());
            Notification::make()->success()->title('Départs regroupés')->body($d->places_reservees.' personnes sur '.$d->places_total.' places. Les clients concernés sont prévenus.')->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Regroupement non fait')->body(collect($e->errors())->flatten()->first())->persistent()->send();
        }
    }
}
