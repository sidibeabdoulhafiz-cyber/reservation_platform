<?php

namespace App\Filament\Support;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/** Colonnes de dates et filtre « Période » communs à toutes les listes de l'administration. */
final class Dates
{
    /**
     * Une date-heure saisie en DEUX champs simples : la date (pré-remplie) et l'heure (sélecteur d'heure).
     * Le vrai champ ($champ) est caché et toujours tenu à jour.
     *
     * @param  \Closure|null  $jourParDefaut  fn (...) => ?string 'AAAA-MM-JJ' (ex. la date de l'événement)
     * @param  \Closure|null  $heureParDefaut  fn (...) => ?string 'HH:MM'
     */
    public static function jourEtHeure(string $champ, string $libelle, ?\Closure $jourParDefaut = null, ?\Closure $heureParDefaut = null, bool $obligatoire = true, ?string $aide = null): array
    {
        $combiner = function (\Filament\Schemas\Components\Utilities\Get $get, \Filament\Schemas\Components\Utilities\Set $set) use ($champ) {
            $j = $get($champ.'_jour');
            $h = $get($champ.'_heure');
            $set($champ, $j && $h ? substr((string) $j, 0, 10).' '.substr((string) $h, 0, 5).':00' : null);
        };
        $hydrater = function (string $partie) use ($champ, $jourParDefaut, $heureParDefaut) {
            return function ($component, \Filament\Schemas\Components\Utilities\Get $get, \Filament\Schemas\Components\Utilities\Set $set) use ($partie, $champ, $jourParDefaut, $heureParDefaut) {
                // Valeur enregistrée : lue sur la fiche elle-même (le champ caché peut ne pas être encore rempli).
                $valeur = $component->getRecord()?->getAttribute($champ) ?? $get($champ);
                if ($valeur) {
                    $d = \Illuminate\Support\Carbon::parse($valeur);
                    $component->state($partie === 'jour' ? $d->format('Y-m-d') : $d->format('H:i'));
                } else {
                    $defaut = $partie === 'jour' ? $jourParDefaut : $heureParDefaut;
                    $component->state($defaut ? $component->evaluate($defaut) : null);
                }
                // Le champ caché n'est rempli que lorsque les deux parties sont connues.
                $j = $partie === 'jour' ? $component->getState() : $get($champ.'_jour');
                $h = $partie === 'heure' ? $component->getState() : $get($champ.'_heure');
                if ($j && $h) {
                    $set($champ, substr((string) $j, 0, 10).' '.substr((string) $h, 0, 5).':00');
                }
            };
        };

        return [
            \Filament\Forms\Components\Hidden::make($champ)
                // Sécurité : au moment d'enregistrer, la valeur est toujours recalculée depuis la date et l'heure saisies.
                ->dehydrateStateUsing(fn ($state, \Filament\Schemas\Components\Utilities\Get $get) => $get($champ.'_jour') && $get($champ.'_heure')
                    ? substr((string) $get($champ.'_jour'), 0, 10).' '.substr((string) $get($champ.'_heure'), 0, 5).':00'
                    : null),
            DatePicker::make($champ.'_jour')->label($libelle.' : date')
                ->native(false)->displayFormat('D d/m/Y')->closeOnDateSelection()->firstDayOfWeek(1)
                ->required($obligatoire)->dehydrated(false)->live()
                ->afterStateHydrated($hydrater('jour'))
                ->afterStateUpdated($combiner)
                ->helperText($aide),
            \Filament\Forms\Components\TimePicker::make($champ.'_heure')->label($libelle.' : heure')
                ->seconds(false)->required($obligatoire)->dehydrated(false)->live()
                ->datalist(collect(range(6, 23))->flatMap(fn ($h) => [sprintf('%02d:00', $h), sprintf('%02d:30', $h)])->all())
                ->afterStateHydrated($hydrater('heure'))
                ->afterStateUpdated($combiner),
        ];
    }

    /** « Créé le » (visible) et « Modifié le » (masqué par défaut), triables. */
    public static function colonnes(): array
    {
        return [
            TextColumn::make('created_at')->label('Créé le')->dateTime('d/m/Y H:i')->sortable()->toggleable(),
            TextColumn::make('updated_at')->label('Modifié le')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    /** Filtre « Période » sur une colonne de date (par défaut la date de création). */
    public static function filtrePeriode(string $colonne = 'created_at', string $nom = 'periode', string $libelle = 'Période'): Filter
    {
        return Filter::make($nom)
            ->label($libelle)
            ->schema([
                DatePicker::make('du')->label('Du')->native(false)->displayFormat('d/m/Y'),
                DatePicker::make('au')->label('Au')->native(false)->displayFormat('d/m/Y'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['du'] ?? null, fn (Builder $q, $date) => $q->whereDate($colonne, '>=', $date))
                ->when($data['au'] ?? null, fn (Builder $q, $date) => $q->whereDate($colonne, '<=', $date)))
            ->indicateUsing(function (array $data) use ($libelle): array {
                $i = [];
                if ($data['du'] ?? null) {
                    $i[] = $libelle.' : à partir du '.\Carbon\Carbon::parse($data['du'])->format('d/m/Y');
                }
                if ($data['au'] ?? null) {
                    $i[] = $libelle.' : jusqu\'au '.\Carbon\Carbon::parse($data['au'])->format('d/m/Y');
                }

                return $i;
            });
    }
}
