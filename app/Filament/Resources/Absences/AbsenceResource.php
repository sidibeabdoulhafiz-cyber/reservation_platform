<?php

namespace App\Filament\Resources\Absences;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\MarquerRembourse;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Absences\Pages\ManageAbsences;
use App\Models\Billet;
use App\Models\Reservation;
use App\Support\Audit;
use App\Support\QuestionAbsence;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Filament\Support\Enums\IconPosition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Clients qui ont payé sans que leur QR code soit scanné, et qui disent ne pas avoir voyagé. */
class AbsenceResource extends Resource
{
    protected static ?string $model = Reservation::class;

    protected static ?string $slug = 'absents-payes';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationLabel = 'Payés, pas scannés';

    protected static ?string $modelLabel = 'client absent';

    protected static ?string $pluralModelLabel = 'Payés, mais QR code jamais scanné';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 5;

    protected static bool $isGloballySearchable = false;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('absence_client', ['oui', 'non'])->with(['user', 'depart.evenement', 'paiements']);
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) QuestionAbsence::aTraiter()->count()) ?: null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->defaultSort('absence_client_at', 'desc')
            ->emptyStateHeading('Personne à vérifier')
            ->emptyStateDescription('Un jour après le voyage, le site demande aux clients payés et jamais scannés s’ils ont voyagé ou s’ils ont été remboursés.')
            ->columns([
                TextColumn::make('user.name')->label('Client')->searchable()->weight('bold')->placeholder('Client supprimé')
                    ->description(fn (Reservation $record) => $record->ref.' · '.$record->quantite.' place'.($record->quantite > 1 ? 's' : '')),
                TextColumn::make('absence_client')->label('Sa réponse')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'oui' ? 'Dit être remboursé' : 'Dit ne pas être remboursé')
                    ->color(fn (string $state) => $state === 'oui' ? 'success' : 'danger')
                    ->description(fn (Reservation $record) => 'Le '.$record->absence_client_at?->format('d/m à H\hi')),
                TextColumn::make('montant')->label('Montant')->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA'),
                TextColumn::make('moyen')->label('Moyen')->wrap()->state(fn (Reservation $record) => $record->consigneRemboursement()),
                TextColumn::make('tel')->label('Téléphone')->state(fn (Reservation $record) => $record->telContact() ?: null)->placeholder('—')
                    ->url(fn (Reservation $record) => ($t = preg_replace('/[^\d+]/', '', $record->telContact())) ? 'tel:'.$t : null)->copyable(),
                TextColumn::make('voyage')->label('Voyage')->wrap()->state(fn (Reservation $record) => $record->depart?->evenement?->titre)
                    ->description(fn (Reservation $record) => $record->depart?->nom.', '.$record->depart?->depart_at?->format('d/m/Y')),
                TextColumn::make('absence_reglee_at')->label('Traité le')->dateTime('d/m/Y H\hi')->placeholder('À traiter'),
            ])
            ->filters([
                TernaryFilter::make('traites')->label('État')->placeholder('Tous')->trueLabel('Traités')->falseLabel('À traiter')->default(false)
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('absence_reglee_at'), false: fn (Builder $query) => $query->whereNull('absence_reglee_at'), blank: fn (Builder $query) => $query),
                SelectFilter::make('absence_client')->label('Sa réponse')->options(['non' => 'Dit ne pas être remboursé', 'oui' => 'Dit être remboursé']),
            ])
            // Un seul bouton : sur téléphone, le nom du client reste visible à côté.
            ->recordActions([ActionGroup::make([
                Action::make('dejaRembourse')->label('Déjà remboursé')->icon('heroicon-o-check')->color('success')->visible(self::aTraiter(...))
                    ->requiresConfirmation()->modalHeading('Ce client a déjà été remboursé ?')
                    ->modalDescription(fn (Reservation $record) => 'Vérifiez votre compte avant de confirmer. La réservation est annulée et notée remboursée.'.($record->absence_client === 'non' ? ' Comme il dit le contraire, le site lui demandera de vérifier.' : ''))
                    ->action(fn (Reservation $record) => self::traiter($record, 'rembourse')),
                Action::make('aRembourser')->label('À rembourser')->icon('heroicon-o-arrow-uturn-left')->color('warning')->visible(self::aTraiter(...))
                    ->requiresConfirmation()->modalHeading('Ajouter ce client dans « À rembourser » ?')
                    ->modalDescription(fn (Reservation $record) => number_format((int) $record->montant, 0, ',', ' ').' FCFA. La réservation est annulée. Aucun argent n’est envoyé ici.')
                    ->action(fn (Reservation $record) => self::traiter($record, 'a_rembourser')),
                Action::make('rien')->label('Rien à rembourser')->icon('heroicon-o-x-mark')->color('gray')->visible(self::aTraiter(...))
                    ->requiresConfirmation()->modalHeading('Rien à rembourser ?')
                    ->modalDescription('Le client était absent par sa faute, ou il a bien voyagé. Sa réservation reste payée et il sort de cette liste.')
                    ->action(fn (Reservation $record) => self::traiter($record, 'rien')),
                Action::make('whatsapp')->label('Écrire au client')->icon('heroicon-o-chat-bubble-left-right')->color('success')
                    ->visible(fn (Reservation $record) => self::aTraiter($record) && Billet::numeroWhatsapp($record->telContact()) !== '')
                    ->url(fn (Reservation $record) => 'https://wa.me/'.Billet::numeroWhatsapp($record->telContact()).'?text='.rawurlencode(self::message($record)), shouldOpenInNewTab: true),
            ])->label('Traiter')->icon('heroicon-m-chevron-down')->iconPosition(IconPosition::After)->button()->size('sm')], position: RecordActionsPosition::BeforeColumns);
    }

    private static function aTraiter(Reservation $record): bool
    {
        return $record->absence_reglee_at === null;
    }

    private static function message(Reservation $r): string
    {
        return 'Bonjour'.($r->user?->name ? ' '.$r->user->name : '').', ici CotaTrans. Votre QR code n’a pas été scanné pour '.($r->depart?->evenement?->titre ?? 'votre voyage').' du '.$r->depart?->depart_at?->format('d/m/Y').' (réservation '.$r->ref.'). '
            .'Nous étudions votre dossier. Pouvez-vous nous dire ce qui s’est passé, et si vous avez déjà reçu un remboursement ? Merci.';
    }

    /** @param 'rembourse'|'a_rembourser'|'rien' $issue */
    private static function traiter(Reservation $r, string $issue): void
    {
        $fait = DB::transaction(function () use ($r, $issue) {
            $admin = auth()->user();
            abort_unless($admin->estAdmin(), 403);
            $frais = Reservation::whereKey($r->getKey())->lockForUpdate()->first();
            if (! $frais || $frais->absence_reglee_at) {
                return false;
            }
            if ($issue !== 'rien' && $frais->statut === ReservationStatus::Payee) {
                app(CancelReservation::class)->handle($frais, $admin);
            }
            if ($issue === 'rembourse') {
                app(MarquerRembourse::class)->handle($frais->fresh(), $admin);
                if ($frais->absence_client === 'oui') {
                    $frais->fresh()->update(['rembourse_client' => 'oui', 'rembourse_client_at' => now()->addSecond()]);   // il l'a déjà dit : on ne lui redemande pas
                }
            }
            $frais->fresh()->update(['absence_reglee_at' => now()]);
            Audit::noter('reservation.absence_reglee', ['rembourse' => 'QR jamais scanné, déjà remboursé : ', 'a_rembourser' => 'QR jamais scanné, à rembourser : ', 'rien' => 'QR jamais scanné, rien à rembourser : '][$issue].$r->ref, $r, ['montant' => (int) $r->montant], null, $admin);

            return true;
        });
        Notification::make()->title($fait ? 'C’est noté' : 'Déjà traité')->color($fait ? 'success' : 'warning')->send();
    }

    public static function getPages(): array
    {
        return ['index' => ManageAbsences::route('/')];
    }
}
