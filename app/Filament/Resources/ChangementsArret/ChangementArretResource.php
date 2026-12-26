<?php

namespace App\Filament\Resources\ChangementsArret;

use App\Actions\Reservations\ChangerArret;
use App\Filament\Resources\ChangementsArret\Pages\ManageChangementsArret;
use App\Models\ChangementArret;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Points de ramassage que les clients demandent à changer : l'administrateur valide ou refuse. */
class ChangementArretResource extends Resource
{
    protected static ?string $model = ChangementArret::class;

    protected static ?string $slug = 'changements-arret';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationLabel = 'Ramassages à valider';

    protected static ?string $modelLabel = 'changement de ramassage';

    protected static ?string $pluralModelLabel = 'changements de ramassage';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        return ((string) ChangementArret::query()->aDecider()->count()) ?: null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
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
            ->poll('15s')
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['reservation.user', 'reservation.zone', 'depart.tarifs.zone', 'depart.evenement', 'depart.vehicule', 'ancienneZone', 'nouvelleZone', 'decideur']))
            ->emptyStateHeading('Aucune demande')
            ->emptyStateDescription('Quand un client demande un autre point de ramassage, sa demande arrive ici.')
            ->columns([
                TextColumn::make('reservation.user.name')->label('Client')->searchable()->weight('bold')
                    ->description(fn (ChangementArret $record) => $record->reservation?->ref.' · '.$record->reservation?->quantite.' place'.($record->reservation?->quantite > 1 ? 's' : '')),
                TextColumn::make('statut')->label('État')->badge()
                    ->formatStateUsing(fn (string $state) => ChangementArret::LIBELLES[$state] ?? $state)
                    ->color(fn (string $state) => [ChangementArret::DEMANDE => 'warning', ChangementArret::ACCEPTE => 'success', ChangementArret::REFUSE => 'danger'][$state] ?? 'gray')
                    ->description(fn (ChangementArret $record) => $record->decide_at ? $record->decideur?->name.', '.$record->decide_at->format('d/m à H\hi') : 'Le '.$record->created_at->format('d/m à H\hi')),
                TextColumn::make('avant')->label('Montait à')->wrap()->state(fn (ChangementArret $record) => $record->avant())
                    ->description(fn (ChangementArret $record) => $record->depart?->vehicule?->nom),
                TextColumn::make('apres')->label('Veut monter à')->wrap()->weight('bold')->state(fn (ChangementArret $record) => $record->apres()),
                TextColumn::make('difference')->label('Prix')->state(fn (ChangementArret $record) => $record->differenceTexte())
                    ->color(fn (ChangementArret $record) => $record->difference === 0 ? 'gray' : 'warning'),
                TextColumn::make('voyage')->label('Voyage')->wrap()->state(fn (ChangementArret $record) => $record->depart?->evenement?->titre)
                    ->description(fn (ChangementArret $record) => $record->depart?->depart_at?->format('d/m/Y')),
            ])
            ->filters([
                SelectFilter::make('statut')->label('État')->options(ChangementArret::LIBELLES),
            ])
            ->recordActions([
                Action::make('valider')->label('Valider')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (ChangementArret $record) => $record->statut === ChangementArret::DEMANDE)
                    ->requiresConfirmation()->modalHeading('Valider ce changement ?')
                    ->modalDescription(fn (ChangementArret $record) => self::explication($record))
                    ->modalSubmitActionLabel(fn (ChangementArret $record) => $record->difference > 0 && ! $record->reservation?->aEncaisser() ? 'Supplément reçu, valider' : 'Valider')
                    ->action(fn (ChangementArret $record) => self::essayer(fn () => app(ChangerArret::class)->valider($record, auth()->user()), 'Changement validé, le client et les contrôleurs sont prévenus')),
                Action::make('refuser')->label('Refuser')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (ChangementArret $record) => $record->statut === ChangementArret::DEMANDE)
                    ->modalHeading('Refuser ce changement ?')->modalSubmitActionLabel('Refuser')
                    ->schema([TextInput::make('motif')->label('Raison envoyée au client (facultatif)')->maxLength(150)
                        ->datalist(['Le car ne s’arrête plus à ce point', 'Votre demande est arrivée trop tard pour changer le trajet', 'Le supplément n’a pas été réglé', 'Trop peu de passagers montent à cet arrêt'])])
                    ->action(fn (ChangementArret $record, array $data) => self::essayer(fn () => app(ChangerArret::class)->rejeter($record, auth()->user(), $data['motif'] ?? null), 'Demande refusée, le client est prévenu')),
            ], position: RecordActionsPosition::BeforeColumns);   // visibles sur téléphone sans faire défiler
    }

    private static function explication(ChangementArret $c): string
    {
        $r = $c->reservation;

        return $r?->user?->name.' : '.$c->avant().' → '.$c->apres().'.'
            .match (true) {
                $c->difference === 0 => ' Le prix ne change pas.',
                (bool) $r?->aEncaisser() => ' Il paiera '.number_format((int) $r->montant + $c->difference, 0, ',', ' ').' FCFA à la montée au lieu de '.number_format((int) $r->montant, 0, ',', ' ').' FCFA.',
                $c->difference > 0 => ' Il a déjà payé : encaissez d’abord le supplément de '.number_format($c->difference, 0, ',', ' ').' FCFA, puis validez.',
                default => ' Il a déjà payé et cet arrêt est moins cher : rien n’est remboursé.',
            }.' Son billet reste valable.';
    }

    private static function essayer(\Closure $faire, string $succes): void
    {
        try {
            $faire();
            Notification::make()->success()->title($succes)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Impossible pour le moment')->body(collect($e->errors())->flatten()->first())->persistent()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageChangementsArret::route('/')];
    }
}
