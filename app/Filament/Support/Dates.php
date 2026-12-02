<?php

namespace App\Filament\Support;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/** Colonnes de dates et filtre « Période » communs à toutes les listes de l'administration. */
final class Dates
{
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
