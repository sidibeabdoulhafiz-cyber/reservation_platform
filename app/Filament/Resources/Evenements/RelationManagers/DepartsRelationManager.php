<?php

namespace App\Filament\Resources\Evenements\RelationManagers;

use App\Filament\Resources\Departs\DepartResource;
use App\Models\Depart;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepartsRelationManager extends RelationManager
{
    protected static string $relationship = 'departs';

    protected static ?string $title = 'Départs et itinéraires';

    protected static ?string $modelLabel = 'départ';

    public function form(Schema $schema): Schema
    {
        return $schema->components(DepartResource::champs(avecEvenement: false))->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('depart_at')
            ->emptyStateHeading('Aucun départ pour le moment')
            ->emptyStateDescription('Trois façons d’ajouter les départs : reprendre des itinéraires déjà enregistrés, importer une image / un PDF / un texte, ou créer un départ à la main.')
            ->emptyStateIcon('heroicon-o-map')
            ->columns([
                TextColumn::make('commune_depart')->label('Départ')->state(fn (Depart $record) => $record->nom)->weight('bold')
                    ->description(fn (Depart $record) => $record->itineraire?->nom),
                TextColumn::make('depart_at')->label('Aller')->dateTime('d/m/Y H:i'),
                TextColumn::make('retour_at')->label('Retour')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('vehicule.nom')->label('Véhicule')->placeholder('—'),
                TextColumn::make('tarifs_count')->label('Arrêts')->counts('tarifs'),
                TextColumn::make('places_reservees')->label('Remplissage')
                    ->formatStateUsing(fn ($state, Depart $record) => $record->places_reservees.' / '.$record->places_total),
                TextColumn::make('statut')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'ouvert' => 'success', 'ferme' => 'warning', default => 'gray'
                    }),
            ])
            ->headerActions([
                \App\Filament\Support\AjoutDepuisBibliotheque::action(fn () => $this->getOwnerRecord()),
                \App\Filament\Support\ImportDocument::action($this->getOwnerRecord(), dansOnglet: true),
                CreateAction::make()->label('Créer à la main')->modalWidth('7xl')->color('gray')
                    ->after(fn (Depart $record) => DepartResource::apresEnregistrement($record)),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('7xl')->after(fn (Depart $record) => DepartResource::apresEnregistrement($record)),
                \App\Filament\Support\SuppressionDeparts::action(),
            ])
            ->toolbarActions([\App\Filament\Support\SuppressionDeparts::enMasse()]);
    }
}
