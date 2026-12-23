<?php

namespace App\Filament\Resources\AvisClients;

use App\Filament\Resources\AvisClients\Pages\ManageAvis;
use App\Models\Avis;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Avis des clients : l'administrateur choisit ceux qui défilent sur l'accueil. Le texte n'est jamais modifiable. */
class AvisResource extends Resource
{
    protected static ?string $model = Avis::class;

    protected static ?string $slug = 'avis';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $navigationLabel = 'Avis des clients';

    protected static ?string $modelLabel = 'avis';

    protected static ?string $pluralModelLabel = 'avis des clients';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $n = Avis::whereNull('vu_at')->count();

        return $n ? (string) $n : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'evenement']))
            ->emptyStateHeading('Aucun avis pour le moment')
            ->emptyStateDescription('Les clients reçoivent la demande le lendemain de l’événement, avec le remerciement. Pour essayer tout de suite : Remerciements, puis « M’envoyer un essai ».')
            ->columns([
                ImageColumn::make('photo')->label('')->circular()->imageSize(40)->state(fn (Avis $record) => $record->photoUrl())->placeholder(fn (Avis $record) => $record->initiales()),
                TextColumn::make('user.name')->label('Client')->searchable()
                    ->description(fn (Avis $record) => $record->evenement?->titre),
                TextColumn::make('note')->label('Note')->sortable()->color('primary')
                    ->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state)),
                TextColumn::make('texte')->label('Avis')->wrap()->searchable()->placeholder('Sans commentaire'),
                TextColumn::make('etat')->label('État')->badge()
                    ->state(fn (Avis $record) => array_values(array_filter([$record->estEssai() ? 'Essai' : null, $record->publie_at ? 'Public' : ($record->vu_at ? 'Privé' : 'Nouveau')])))
                    ->color(fn (string $state) => ['Public' => 'success', 'Nouveau' => 'warning', 'Essai' => 'info'][$state] ?? 'gray')
                    ->description(fn (Avis $record) => match ($record->accord_public) {
                        true => $record->publie_at && $record->estEssai() ? 'Vous seul le voyez sur l’accueil' : null, false => 'Le client refuse la publication', default => 'Le client n’a pas répondu pour la publication',
                    }),
                TextColumn::make('updated_at')->label('Reçu le')->dateTime('d/m/Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('etat')->label('État')->options(['nouveau' => 'Nouveaux', 'public' => 'Publics', 'prive' => 'Privés', 'essai' => 'Essais'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'nouveau' => $query->whereNull('vu_at'),
                        'public' => $query->whereNotNull('publie_at'),
                        'prive' => $query->whereNotNull('vu_at')->whereNull('publie_at'),
                        'essai' => $query->essais(),
                        default => $query,
                    }),
                SelectFilter::make('note')->options([5 => '5 étoiles', 4 => '4 étoiles', 3 => '3 étoiles', 2 => '2 étoiles', 1 => '1 étoile']),
                SelectFilter::make('evenement_id')->label('Événement')->relationship('evenement', 'titre')->searchable()->preload(),
            ])
            ->recordActions([
                Action::make('publier')->label('Rendre public')->icon('heroicon-o-eye')
                    ->visible(fn (Avis $record) => ! $record->publie_at && $record->accord_public)
                    ->action(fn (Avis $record) => $record->decider(true)),
                Action::make('garder')->label('Garder privé')->tooltip('Garder privé')->iconButton()->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (Avis $record) => $record->publie_at || ! $record->vu_at)
                    ->action(fn (Avis $record) => $record->decider(false)),
                DeleteAction::make()->iconButton()->tooltip('Supprimer')->modalDescription('L’avis et sa photo seront supprimés définitivement. Pour seulement le retirer du site, choisissez « Garder privé ».'),
            ])
            ->toolbarActions([
                BulkAction::make('publierPlusieurs')->label('Rendre publics')->icon('heroicon-o-eye')->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $records->each->decider(true);
                        $refus = $records->reject(fn (Avis $a) => $a->accord_public)->count();
                        Notification::make()->success()->title(($records->count() - $refus).' avis publics')
                            ->body($refus ? $refus.' restent privés : le client n’a pas donné son accord.' : null)->send();
                    }),
                BulkAction::make('garderPlusieurs')->label('Garder privés')->icon('heroicon-o-eye-slash')->color('gray')->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $records->each->decider(false)),
            ]);
    }

    public static function getWidgets(): array
    {
        return [Widgets\BilanAvis::class];
    }

    public static function getPages(): array
    {
        return ['index' => ManageAvis::route('/')];
    }
}
