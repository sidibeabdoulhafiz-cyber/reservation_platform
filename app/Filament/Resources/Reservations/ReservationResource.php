<?php

namespace App\Filament\Resources\Reservations;

use App\Actions\Departs\CopierDepartsVersJour;
use App\Actions\Reservations\CancelReservation;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Models\Evenement;
use App\Models\Reservation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use App\Filament\Support\Dates;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'zone', 'dernierChangementArret.ancienneZone', 'depart.evenement', 'typeBillet.evenement', 'billets', 'paiements.verificateur', 'reservationVip.evenement', 'voyageGroupe']))
            ->columns([
                TextColumn::make('ref')->label('Référence')->searchable()->copyable(),
                TextColumn::make('user.name')->label('Client')->searchable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('evenement')->label('Événement')
                    ->state(fn (Reservation $record) => $record->evenement()?->titre)
                    ->description(fn (Reservation $record) => $record->reservationVip ? 'Transport privé '.$record->reservationVip->ref.' · '.$record->nature_paiement
                        : ($record->voyageGroupe ? 'Voyage de groupe '.$record->voyageGroupe->ref.' · '.$record->nature_paiement : $record->zone?->nom.(($avant = $record->arretAvant()) ? ' (avant : '.$avant.')' : ''))),
                TextColumn::make('date_choisie')->label('Date choisie')->weight('bold')
                    ->state(fn (Reservation $record) => ucfirst((string) $record->dateVoyage('D j M')) ?: null)
                    ->description(fn (Reservation $record) => $record->depart ? 'Car : '.$record->depart->depart_at->locale('fr')->translatedFormat('D j M · H\hi') : null)
                    ->placeholder('—'),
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
                        if ($record->renfort_at) {
                            return 'Véhicule supplémentaire à prévoir';
                        }
                        if ($record->annulee_client_at && $record->statut === ReservationStatus::Annulee) {
                            return 'Par le client le '.$record->annulee_client_at->format('d/m à H\hi').($record->remboursement_a_faire || $record->rembourse_at ? '' : ' · rien à rembourser');
                        }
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
                self::filtreDate(),
                SelectFilter::make('promotion_id')->label('Promotion')->relationship('promotion', 'nom'),
                SelectFilter::make('type')->label('Type')->options(\App\Enums\ReservationType::class),
                SelectFilter::make('vip')->label('Transport privé')->searchable()
                    ->options(fn () => \App\Models\ReservationVip::query()->latest('id')->limit(200)->pluck('ref', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q->where('reservation_vip_id', $id))),
                SelectFilter::make('groupe')->label('Voyage de groupe')->searchable()
                    ->options(fn () => \App\Models\VoyageGroupe::query()->latest('id')->limit(200)->pluck('ref', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q->where('voyage_groupe_id', $id))),
                \Filament\Tables\Filters\TernaryFilter::make('jour_j_at')->label('Paiement le jour J')->nullable(),
                // Annulées par le client sans avoir payé : hors de la liste, il n'y a plus rien à faire.
                \Filament\Tables\Filters\TernaryFilter::make('annulee_client_at')->label('Annulées par le client, rien payé')->placeholder('Affichées')->trueLabel('Seulement elles')->falseLabel('Masquées')->default(false)
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('annulee_client_at')->where('remboursement_a_faire', false)->whereNull('rembourse_at'),
                        false: fn (Builder $query) => $query->where(fn (Builder $w) => $w->whereNull('annulee_client_at')->orWhere('remboursement_a_faire', true)->orWhereNotNull('rembourse_at')), blank: fn (Builder $query) => $query),
                \Filament\Tables\Filters\TernaryFilter::make('remboursement_a_faire')->label('Remboursement à faire'),
            ])
            ->recordActions([
                Action::make('rembourse')
                    ->label('Marquer remboursé')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('À faire seulement après avoir réellement remboursé le client (Wave ou autre). Aucun argent n’est envoyé ici. Le site demandera au client de confirmer.')
                    ->visible(fn (Reservation $record) => (bool) $record->remboursement_a_faire && ! $record->rembourse_at)
                    ->action(function (Reservation $record) {
                        app(\App\Actions\Reservations\MarquerRembourse::class)->handle($record, auth()->user());
                        Notification::make()->title('Remboursement noté')->success()->send();
                    }),
                Action::make('annuler')
                    ->label('Annuler')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Reservation $record) => $record->statut === ReservationStatus::Payee
                        ? 'Cette réservation est payée : '.number_format((int) $record->montant, 0, ',', ' ').' FCFA seront ajoutés à « À rembourser » sur le tableau de bord. Les billets ne seront plus valables.'
                        : 'Les places sont libérées et les billets ne seront plus valables.')
                    ->visible(fn (Reservation $record) => $record->statut !== ReservationStatus::Annulee)
                    ->action(function (Reservation $record) {
                        app(CancelReservation::class)->handle($record, auth()->user());
                        Notification::make()->title('Réservation annulée')->success()->send();
                    }),
            ]);
    }

    /** Réservations pour un jour précis de l'événement (car, billet de ce jour, ou pass valable ce jour-là). */
    private static function filtreDate(): Filter
    {
        return Filter::make('date_choisie')
            ->schema([DatePicker::make('jour')->label('Date choisie')->native(false)->displayFormat('D d/m/Y')->closeOnDateSelection()])
            ->query(function (Builder $query, array $data): Builder {
                if (blank($data['jour'] ?? null)) {
                    return $query;
                }
                $jour = Carbon::parse($data['jour'])->startOfDay();
                $cle = $jour->toDateString();
                // Seuls les événements qui ont ce jour : le jour d'un car dépend des jours de son événement.
                $evenements = Evenement::with(['departs', 'typesBillets'])->where('debut_at', '<', $jour->copy()->addDay())->get()
                    ->filter(fn (Evenement $e) => $e->joursListe()->contains(fn ($j) => $j->toDateString() === $cle));
                $departs = $evenements->flatMap(fn (Evenement $e) => $e->departs->filter(fn ($d) => CopierDepartsVersJour::jourDuDepart($e, $d) === $cle)->modelKeys());
                $types = $evenements->flatMap(fn (Evenement $e) => $e->typesBillets->filter(fn ($t) => ! $t->jour || $t->jour->toDateString() === $cle)->modelKeys());

                return $query->where(fn (Builder $q) => $q->whereIn('depart_id', $departs)->orWhereIn('type_billet_id', $types)
                    ->orWhereHas('reservationVip', fn ($v) => $v->whereDate('depart_at', $cle))
                    ->orWhereHas('voyageGroupe', fn ($g) => $g->whereDate('aller_at', $cle)));
            })
            ->indicateUsing(fn (array $data) => filled($data['jour'] ?? null) ? 'Date choisie : '.Carbon::parse($data['jour'])->format('d/m/Y') : null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReservations::route('/'),
        ];
    }
}
