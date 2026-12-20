<?php

namespace App\Filament\Resources\Reservations;

use App\Actions\Reservations\CancelReservation;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Models\Reservation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use App\Filament\Support\Dates;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ReservationResource extends Resource
{
    protected static ?string $model = Reservation::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Réservations';

    protected static ?string $modelLabel = 'réservation';

    protected static ?string $pluralModelLabel = 'réservations';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'zone', 'depart.evenement', 'typeBillet', 'billets', 'paiements.verificateur', 'reservationVip.evenement', 'voyageGroupe']))
            ->columns([
                TextColumn::make('ref')->label('Référence')->searchable()->copyable(),
                TextColumn::make('user.name')->label('Client')->searchable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('evenement')->label('Événement')
                    ->state(fn (Reservation $record) => $record->evenement()?->titre)
                    ->description(fn (Reservation $record) => $record->reservationVip ? 'Transport privé '.$record->reservationVip->ref.' · '.$record->nature_paiement
                        : ($record->voyageGroupe ? 'Voyage de groupe '.$record->voyageGroupe->ref.' · '.$record->nature_paiement : $record->zone?->nom)),
                TextColumn::make('quantite')->label('Passagers')
                    ->description(fn (Reservation $record) => Str::limit(implode(', ', $record->nomsPassagers()), 60))
                    ->tooltip(fn (Reservation $record) => implode("\n", $record->nomsPassagers())),
                TextColumn::make('controles')->label('Contrôles A / R')
                    ->state(fn (Reservation $record) => $record->billets->isEmpty() ? null
                        : $record->billets->whereNotNull('aller_scanne_at')->count().' / '.$record->billets->whereNotNull('retour_scanne_at')->count().' sur '.$record->billets->count())
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('montant')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->description(fn (Reservation $record) => $record->remiseUnitaire() > 0 ? 'Promo −'.number_format($record->remiseUnitaire() * $record->quantite, 0, ',', ' ').' F' : null)
                    ->sortable(),
                TextColumn::make('statut')->badge()
                    ->description(function (Reservation $record) {
                        if (! $record->jour_j_at) {
                            return null;
                        }
                        $p = $record->paiements->first(fn ($p) => str_starts_with((string) $p->fournisseur, 'jour_j_'));

                        return match (true) {
                            $p !== null => 'Encaissé à la montée · '.(\App\Actions\Reservations\EncaisserJourJ::MOYENS[substr($p->fournisseur, 7)] ?? '').' · '.$p->verificateur?->name,
                            $record->aEncaisser() => 'Paiement le jour J',
                            default => null,
                        };
                    }),
                TextColumn::make('created_at')->label('Créée le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('updated_at')->label('Modifiée le')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Dates::filtrePeriode(),
                SelectFilter::make('statut')->options(ReservationStatus::class),
                // Toutes les réservations d'un événement (car, billet d'entrée ou transport privé), public ou privé.
                SelectFilter::make('evenement')->label('Événement')->searchable()
                    ->options(fn () => \App\Models\Evenement::query()->orderByDesc('debut_at')->get()->mapWithKeys(fn ($e) => [$e->id => $e->titre.($e->estPrive() ? ' (privé)' : '')])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q->where(fn (Builder $w) => $w
                        ->whereHas('depart', fn ($d) => $d->where('evenement_id', $id))
                        ->orWhereHas('typeBillet', fn ($t) => $t->where('evenement_id', $id))
                        ->orWhereHas('reservationVip', fn ($v) => $v->where('evenement_id', $id))))),
                SelectFilter::make('promotion_id')->label('Promotion')->relationship('promotion', 'nom'),
                SelectFilter::make('type')->label('Type')->options(\App\Enums\ReservationType::class),
                SelectFilter::make('vip')->label('Transport privé')->searchable()
                    ->options(fn () => \App\Models\ReservationVip::query()->latest('id')->limit(200)->pluck('ref', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q->where('reservation_vip_id', $id))),
                SelectFilter::make('groupe')->label('Voyage de groupe')->searchable()
                    ->options(fn () => \App\Models\VoyageGroupe::query()->latest('id')->limit(200)->pluck('ref', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q->where('voyage_groupe_id', $id))),
                \Filament\Tables\Filters\TernaryFilter::make('jour_j_at')->label('Paiement le jour J')->nullable(),
                \Filament\Tables\Filters\TernaryFilter::make('remboursement_a_faire')->label('Remboursement à faire'),
            ])
            ->recordActions([
                Action::make('rembourse')
                    ->label('Marquer remboursé')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('À faire seulement après avoir réellement remboursé le client (Wave ou autre). Rien n\'est envoyé automatiquement.')
                    ->visible(fn (Reservation $record) => (bool) $record->remboursement_a_faire && ! $record->rembourse_at)
                    ->action(function (Reservation $record) {
                        $record->update(['rembourse_at' => now(), 'remboursement_a_faire' => false]);
                        \App\Support\Audit::noter('reservation.remboursee', 'Remboursement confirmé : '.$record->ref, $record, ['montant' => (int) $record->montant]);
                        Notification::make()->title('Remboursement noté')->success()->send();
                    }),
                Action::make('annuler')
                    ->label('Annuler')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Reservation $record) => $record->statut !== ReservationStatus::Annulee)
                    ->action(function (Reservation $record) {
                        app(CancelReservation::class)->handle($record, auth()->user());
                        Notification::make()->title('Réservation annulée')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReservations::route('/'),
        ];
    }
}
