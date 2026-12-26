<?php

namespace App\Filament\Resources\JournalEmails;

use App\Filament\Resources\JournalEmails\Pages\ManageJournalEmails;
use App\Filament\Resources\JournalEmails\Widgets\BilanEmails;
use App\Filament\Support\Dates;
use App\Models\JournalEmail;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Suivi des e-mails, en lecture seule : à qui, quoi, par quel service, et ce que chaque e-mail est devenu. */
class JournalEmailResource extends Resource
{
    protected static ?string $model = JournalEmail::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $navigationLabel = 'Suivi des e-mails';

    protected static ?string $modelLabel = 'e-mail';

    protected static ?string $pluralModelLabel = 'suivi des e-mails';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 8;

    /** Type technique => nom clair. */
    public const TYPES = [
        'CodeVerification' => 'Code de vérification', 'ResetPassword' => 'Mot de passe oublié',
        'ReservationCreee' => 'Réservation créée', 'PaiementRecu' => 'Reçu de paiement', 'PaiementRefuse' => 'Paiement refusé',
        'BilletsConfirmes' => 'Billets', 'RappelDepart' => 'Rappel de départ', 'InfoTrajet' => 'Information trajet', 'DepartAnnule' => 'Départ annulé',
        'RemerciementEvenement' => 'Remerciement', 'CommuniqueClient' => 'Communiqué', 'SuiviRemboursement' => 'Suivi de remboursement', 'InfoVip' => 'Transport privé', 'InfoDossierTransport' => 'Groupe ou contrat',
        'NouveauMessage' => 'Message reçu du site', 'AccuseReception' => 'Accusé de réception', 'ReponseMessage' => 'Réponse à un message',
        'VehiculeAPrevoir' => 'Alerte équipe',
    ];

    /** Résultat => [nom clair, couleur]. */
    public const RESULTATS = [
        'recu' => ['Reçu', 'success'], 'ouvert' => ['Reçu et ouvert', 'success'],
        'attente' => ['Parti, confirmation en attente', 'gray'], 'parti' => ['Parti, réception non confirmée', 'gray'],
        'retarde' => ['Retardé, nouvel essai', 'warning'], 'refuse' => ['Non reçu', 'warning'],
        'spam' => ['Signalé comme spam', 'warning'], 'echec' => ['Jamais parti', 'warning'],
    ];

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('60s')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('destinataire')->label('Envoyé à')->wrap()
                    ->state(fn (JournalEmail $record) => $record->user?->name ?: $record->destinataire)
                    ->description(fn (JournalEmail $record) => $record->user ? $record->destinataire : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q
                        ->where('destinataire', 'like', "%{$search}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")))),
                TextColumn::make('type')->label('E-mail')->wrap()->searchable(['sujet'])
                    ->state(fn (JournalEmail $record) => self::TYPES[$record->type] ?? $record->sujet ?? 'E-mail')
                    ->description(fn (JournalEmail $record) => isset(self::TYPES[$record->type]) ? $record->sujet : null),
                TextColumn::make('resultat')->label('Résultat')->badge()->state(fn (JournalEmail $record) => $record->resultat())
                    ->formatStateUsing(fn (string $state) => self::RESULTATS[$state][0])->color(fn (string $state) => self::RESULTATS[$state][1])
                    ->description(fn (JournalEmail $record) => $record->erreur ?: ($record->suivi_raison ?: $record->suivi_at?->format('d/m à H:i')))->wrap(),
                TextColumn::make('service')->label('Service')->placeholder('—')
                    ->formatStateUsing(fn (string $state) => ['brevo' => 'Brevo', 'lws' => 'Boîte LWS'][$state] ?? 'Autre')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('resultat')->label('Résultat')
                    ->options(['recu' => 'Reçus', 'refuse' => 'Partis mais non reçus', 'sans' => 'Réception non confirmée', 'echec' => 'Jamais partis'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'recu' => $query->where('statut', 'remis')->whereIn('suivi', ['recu', 'ouvert', 'spam']),
                        'refuse' => $query->where('statut', 'remis')->where('suivi', 'refuse'),
                        'sans' => $query->where('statut', 'remis')->where(fn ($q) => $q->whereNull('suivi')->orWhere('suivi', 'retarde')),
                        'echec' => $query->where('statut', 'echec'),
                        default => $query,
                    }),
                SelectFilter::make('type')->label('Type d’e-mail')->options(self::TYPES)->searchable(),
                SelectFilter::make('service')->label('Service')->options(['brevo' => 'Brevo', 'lws' => 'Boîte LWS', 'autre' => 'Autre']),
                Dates::filtrePeriode(),
            ]);
    }

    public static function getWidgets(): array
    {
        return [BilanEmails::class];
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournalEmails::route('/')];
    }
}
