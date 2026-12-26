<?php

namespace App\Filament\Resources\Reclamations;

use App\Actions\Reservations\MarquerRembourse;
use App\Filament\Resources\Reclamations\Pages\ManageReclamations;
use App\Models\Billet;
use App\Models\Reservation;
use App\Support\EnvoiRemboursements;
use App\Support\ImagePropre;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Filament\Support\Enums\IconPosition;
use Illuminate\Database\Eloquent\Builder;

/** Remboursés selon l'équipe, mais le client dit n'avoir rien reçu. Page à part : rien sur le tableau de bord. */
class ReclamationResource extends Resource
{
    protected static ?string $model = Reservation::class;

    protected static ?string $slug = 'remboursements-reclames';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $navigationLabel = 'Remboursements réclamés';

    protected static ?string $modelLabel = 'remboursement réclamé';

    protected static ?string $pluralModelLabel = 'Le client réclame toujours son remboursement';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 4;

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
        return parent::getEloquentQuery()->reclamees()->with(['user', 'depart.evenement', 'typeBillet.evenement', 'reservationVip', 'voyageGroupe', 'paiements']);
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) Reservation::query()->reclamees()->whereNull('reclamation_close_at')->count()) ?: null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'gray';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('60s')
            ->defaultSort('rembourse_client_at', 'desc')
            ->emptyStateHeading('Aucune réclamation')
            ->emptyStateDescription('Quand un client répond « Non, je n’ai rien reçu » après votre remboursement, il arrive ici.')
            ->columns([
                TextColumn::make('user.name')->label('Client')->searchable()->weight('bold')->placeholder('Client supprimé')
                    ->description(fn (Reservation $record) => $record->ref.($record->depart ? ' · '.$record->depart->evenement?->titre : '')),
                TextColumn::make('montant')->label('Montant')->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA'),
                TextColumn::make('tel')->label('Téléphone')->state(fn (Reservation $record) => $record->telContact() ?: null)->placeholder('—')
                    ->url(fn (Reservation $record) => ($t = preg_replace('/[^\d+]/', '', $record->telContact())) ? 'tel:'.$t : null)->copyable(),
                TextColumn::make('moyen')->label('Moyen')->wrap()->state(fn (Reservation $record) => $record->consigneRemboursement()),
                TextColumn::make('rembourse_at')->label('Vous avez remboursé')->dateTime('d/m/Y H\hi'),
                TextColumn::make('rembourse_client_at')->label('Le client dit non')->dateTime('d/m/Y H\hi'),
                TextColumn::make('preuve')->label('Preuve')->badge()
                    ->state(fn (Reservation $record) => match (true) {
                        $record->rembourse_reference && $record->rembourse_preuve => 'Référence et capture',
                        (bool) $record->rembourse_reference => 'Référence',
                        (bool) $record->rembourse_preuve => 'Capture',
                        default => 'Aucune',
                    })
                    ->color(fn (string $state) => $state === 'Aucune' ? 'gray' : 'success')
                    ->description(fn (Reservation $record) => match (true) {
                        $record->preuve_envoi_at !== null => 'Envoi prévu le '.$record->preuve_envoi_at->format('d/m à H\hi'),
                        $record->preuve_envoyee_at !== null => 'Envoyée le '.$record->preuve_envoyee_at->format('d/m à H\hi'),
                        default => $record->rembourse_reference,
                    }),
                TextColumn::make('reclamation_close_at')->label('Réglé le')->dateTime('d/m/Y H\hi')->placeholder('En cours'),
            ])
            ->filters([
                TernaryFilter::make('reglees')->label('État')->placeholder('Toutes')->trueLabel('Réglées')->falseLabel('En cours')->default(false)
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('reclamation_close_at'), false: fn (Builder $query) => $query->whereNull('reclamation_close_at'), blank: fn (Builder $query) => $query),
            ])
            // Un seul bouton : sur téléphone, le nom du client reste visible à côté.
            ->recordActions([ActionGroup::make([
                Action::make('preuve')->label('Ajouter la preuve')->icon('heroicon-o-paper-clip')->color('info')
                    ->modalHeading('Preuve du remboursement')
                    ->modalDescription(fn () => EnvoiRemboursements::delaiPreuve() < 0 ? 'La preuve est gardée ici. Elle n’est pas envoyée au client (choix fait dans Réglages).'
                        : 'Le client recevra cette preuve par e-mail '.mb_strtolower(EnvoiRemboursements::DELAIS[EnvoiRemboursements::delaiPreuve()] ?? 'bientôt').', avec un lien pour confirmer. Ce délai se change dans Réglages.')->modalSubmitActionLabel('Enregistrer')
                    ->fillForm(fn (Reservation $record) => ['reference' => $record->rembourse_reference])
                    ->schema([
                        TextInput::make('reference')->label('Référence du virement (facultatif)')->maxLength(120),
                        FileUpload::make('capture')->label('Capture du virement (facultatif)')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)->disk('local')->visibility('private')
                            ->saveUploadedFileUsing(fn ($file) => ImagePropre::stocker($file, 'preuves', 'local'))
                            ->helperText('Vérifiez qu’elle ne montre que ce virement, pas votre solde ni d’autres clients. Laissez vide pour garder la capture actuelle.'),
                    ])
                    ->action(function (Reservation $record, array $data) {
                        $preuve = array_filter(['rembourse_reference' => trim((string) ($data['reference'] ?? '')), 'rembourse_preuve' => $data['capture'] ?? null]);
                        if (! $preuve) {
                            Notification::make()->warning()->title('Ajoutez une référence ou une capture')->send();

                            return;
                        }
                        $record->update($preuve + EnvoiRemboursements::programmerPreuve($record));
                        Notification::make()->success()->title('Preuve enregistrée')->body($record->preuve_envoi_at ? 'Envoi au client prévu le '.$record->preuve_envoi_at->format('d/m à H\hi').'.' : null)->send();
                    }),
                Action::make('voir')->label('Voir la capture')->icon('heroicon-o-eye')->color('gray')
                    ->visible(fn (Reservation $record) => (bool) $record->rembourse_preuve)
                    ->url(fn (Reservation $record) => route('captures.remboursement', $record), shouldOpenInNewTab: true),
                Action::make('whatsapp')->label('Écrire au client')->icon('heroicon-o-chat-bubble-left-right')->color('success')
                    ->visible(fn (Reservation $record) => ! $record->reclamation_close_at && Billet::numeroWhatsapp($record->telContact()) !== '')
                    ->url(fn (Reservation $record) => 'https://wa.me/'.Billet::numeroWhatsapp($record->telContact()).'?text='.rawurlencode(self::message($record)), shouldOpenInNewTab: true),
                Action::make('regler')->label('Régler')->icon('heroicon-o-check')->color('primary')
                    ->visible(fn (Reservation $record) => ! $record->reclamation_close_at)
                    ->modalHeading('Comment cette réclamation est-elle réglée ?')->modalSubmitActionLabel('Valider')
                    ->schema([Radio::make('issue')->label('Résultat')->required()->options([
                        'recu' => 'L’argent est bien arrivé : dossier clos',
                        'refaire' => 'Le virement n’est pas passé : à rembourser de nouveau',
                    ])->descriptions(['refaire' => 'Le client revient dans « À rembourser ».'])])
                    ->action(function (Reservation $record, array $data) {
                        $fait = app(MarquerRembourse::class)->reglerReclamation($record, auth()->user(), $data['issue']);
                        Notification::make()->title($fait ? 'Réclamation réglée' : 'Déjà réglée')->color($fait ? 'success' : 'warning')->send();
                    }),
            ])->label('Traiter')->icon('heroicon-m-chevron-down')->iconPosition(IconPosition::After)->button()->size('sm')], position: RecordActionsPosition::BeforeColumns);
    }

    private static function message(Reservation $r): string
    {
        return 'Bonjour'.($r->user?->name ? ' '.$r->user->name : '').', ici CotaTrans. Vous nous avez dit ne pas avoir reçu votre remboursement pour la réservation '.$r->ref.'. '
            .'Nous avons noté un envoi de '.number_format((int) $r->montant, 0, ',', ' ').' FCFA, enregistré le '.$r->rembourse_at->format('d/m/Y').($r->rembourse_reference ? ', référence '.$r->rembourse_reference : '').'. '
            .'Pouvez-vous vérifier l’historique de votre compte mobile money et nous dire sur quel numéro vous attendez l’argent ? Merci, nous réglons cela avec vous.';
    }

    public static function getPages(): array
    {
        return ['index' => ManageReclamations::route('/')];
    }
}
