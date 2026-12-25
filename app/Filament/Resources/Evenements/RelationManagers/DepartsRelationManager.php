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

    #[\Livewire\Attributes\On('retours-regles')]
    public function actualiserRetours(): void {}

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
                TextColumn::make('retour_at')->label('Retour')->state(fn (\App\Models\Depart $record) => $record->retourTexte('d/m/Y H:i'))->placeholder('—'),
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
                \App\Filament\Support\RetourDeparts::action(fn () => $this->getOwnerRecord()),
                $this->actionCopierJour(),
                \App\Filament\Support\AjoutDepuisBibliotheque::action(fn () => $this->getOwnerRecord()),
                \App\Filament\Support\ImportDocument::action($this->getOwnerRecord(), dansOnglet: true),
                CreateAction::make()->label('Créer à la main')->modalWidth('7xl')->color('gray')
                    ->after(fn (Depart $record) => DepartResource::apresEnregistrement($record)),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('7xl')->after(fn (Depart $record) => DepartResource::apresEnregistrement($record)),
                \App\Actions\Departs\CopierDepartsVersJour::actionLigne(),
                \App\Filament\Support\AnnulationDepart::action(),
                \App\Filament\Support\SuppressionDeparts::action(),
            ])
            ->toolbarActions([\App\Filament\Support\RetourDeparts::enMasse(), \App\Filament\Support\FusionDeparts::enMasse(), \App\Filament\Support\SuppressionDeparts::enMasse()]);
    }

    /** Événement sur plusieurs jours : recopier en un clic les départs d'un jour sur un autre jour. */
    private function actionCopierJour(): \Filament\Actions\Action
    {
        $options = fn () => \App\Filament\Resources\TypesBillets\TypeBilletResource::optionsJours($this->getOwnerRecord());
        $jourAvecDeparts = function () {
            $evt = $this->getOwnerRecord();

            return $evt->departs()->where('statut', '!=', 'annule')->get()
                ->map(fn (Depart $d) => \App\Actions\Departs\CopierDepartsVersJour::jourDuDepart($evt, $d))->unique()->values();
        };

        return \Filament\Actions\Action::make('copierJour')->label('Copier les départs sur un autre jour')
            ->icon('heroicon-o-document-duplicate')->color('primary')
            ->visible(fn () => $this->getOwnerRecord()->surPlusieursJours() && $this->getOwnerRecord()->departs()->exists())
            ->modalDescription('Les départs du jour choisi (véhicule, itinéraire, arrêts, prix, heures de ramassage) sont recopiés sur l’autre jour, vides de réservations. Les départs existants et leurs réservations ne changent pas. Vous pourrez ensuite modifier chaque copie (heure, véhicule, chauffeur).')
            ->schema([
                \Filament\Forms\Components\Select::make('source')->label('Recopier les départs du')->options($options)->required()
                    ->default(fn () => $jourAvecDeparts()->first()),
                \Filament\Forms\Components\Select::make('cible')->label('Vers le')->options($options)->required()->different('source')
                    ->default(fn () => collect(array_keys($options()))->diff($jourAvecDeparts())->first()),
            ])
            ->action(function (array $data) {
                $n = app(\App\Actions\Departs\CopierDepartsVersJour::class)->handle($this->getOwnerRecord(), $data['source'], $data['cible']);
                \Filament\Notifications\Notification::make()
                    ->title($n > 0 ? $n.' départ(s) créé(s) pour le '.\App\Models\Evenement::libelleJour($data['cible']) : 'Aucun départ à copier')
                    ->body($n > 0 ? 'Les clients peuvent maintenant choisir ce jour sur la page de l’événement.' : 'Ce jour n’a pas de départ, ou ils existent déjà sur le jour choisi.')
                    ->color($n > 0 ? 'success' : 'warning')->send();
            });
    }
}
