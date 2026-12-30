<?php

namespace App\Filament\Resources\TransportsReguliers;

use App\Actions\Groupes\GererTransportRegulier;
use App\Enums\StatutTransportRegulier;
use App\Filament\Concerns\GereDossiersTransport;
use App\Filament\Resources\TransportsReguliers\Pages\ManageTransportsReguliers;
use App\Models\TransportRegulier;
use App\Support\TransportGroupe;
use BackedEnum;
use App\Support\ExempleEmail;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** Transport régulier (élèves, étudiants, personnel) : devis mensuel, contrat, véhicules et chauffeurs affectés. */
class TransportRegulierResource extends Resource
{
    use GereDossiersTransport;

    protected static ?string $model = TransportRegulier::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $slug = 'transports-reguliers';

    protected static ?string $navigationLabel = 'Transport régulier';

    protected static ?string $modelLabel = 'contrat de transport régulier';

    protected static ?string $pluralModelLabel = 'transports réguliers';

    protected static string|\UnitEnum|null $navigationGroup = 'Groupes et contrats';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = TransportRegulier::whereIn('statut', [StatutTransportRegulier::Demande->value, StatutTransportRegulier::Accepte->value])->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Devis à faire ou contrats à démarrer';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'affectations.vehicule', 'affectations.conducteur']))
            ->columns([
                TextColumn::make('ref')->label('Référence')->searchable()->copyable()
                    ->description(fn (TransportRegulier $t) => $t->contact_nom.' · '.$t->contact_tel),
                TextColumn::make('etablissement')->label('Établissement')->searchable()->wrap()
                    ->description(fn (TransportRegulier $t) => $t->libelleType().' · '.$t->commune_etablissement),
                TextColumn::make('effectif')->label('Effectif')->sortable()
                    ->description(fn (TransportRegulier $t) => $t->libelleService()),
                TextColumn::make('date_debut')->label('Période')->date('d/m/Y')->sortable()
                    ->description(fn (TransportRegulier $t) => $t->date_fin ? 'jusqu’au '.$t->date_fin->format('d/m/Y') : 'sans date de fin'),
                TextColumn::make('prix_mensuel')->label('Prix / mois')
                    ->formatStateUsing(fn ($state) => static::fcfa((int) $state) ?? 'À chiffrer')->placeholder('À chiffrer'),
                TextColumn::make('statut')->badge()->sortable(),
                TextColumn::make('affectation')->label('Véhicules')->placeholder('Non affecté')
                    ->state(fn (TransportRegulier $t) => $t->affectations->map(fn ($a) => $a->vehicule?->nom)->filter()->implode(', ') ?: null)
                    ->description(fn (TransportRegulier $t) => $t->affectations->map(fn ($a) => $a->conducteur?->name)->filter()->implode(', ') ?: null),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutTransportRegulier::class)->multiple(),
                SelectFilter::make('type_client')->label('Type')->options(TransportGroupe::TYPES_CLIENT),
            ])
            ->recordActions([
                Action::make('devis')->label('Envoyer un devis')->icon('heroicon-o-document-text')->color('info')
                    ->visible(fn (TransportRegulier $t) => in_array($t->statut, [StatutTransportRegulier::Demande, StatutTransportRegulier::DevisEnvoye, StatutTransportRegulier::Accepte], true))
                    ->modalDescription(fn (TransportRegulier $t) => $t->etablissement.' · '.$t->effectif.' personnes · '.$t->libelleService().', '.$t->libelleJours())
                    ->fillForm(fn (TransportRegulier $t) => ['prix' => $t->prix_mensuel, 'nb_vehicules' => $t->nb_vehicules, 'date_debut' => $t->date_debut, 'date_fin' => $t->date_fin, 'message' => $t->message_client])
                    ->schema([
                        TextInput::make('prix')->label('Prix mensuel')->integer()->required()->minValue(1000)->suffix('FCFA / mois'),
                        TextInput::make('nb_vehicules')->label('Nombre de véhicules')->integer()->minValue(1)->maxValue(200),
                        DatePicker::make('date_debut')->label('Début du contrat')->required(),
                        DatePicker::make('date_fin')->label('Fin du contrat'),
                        Textarea::make('message')->label('Détail du devis (visible par le client)')->rows(3)->maxLength(1500)
                            ->placeholder('Ex. 3 circuits (Yopougon, Abobo, Cocody), 2 minicars de 30 places et 1 car de 50 places, aller 6 h 30, retour 17 h.'),
                    ])
                    ->extraModalFooterActions(ExempleEmail::bouton())
                    ->action(fn (TransportRegulier $t, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments,
                        fn () => GererTransportRegulier::emailDevis($t, (int) $data['prix'], $data['nb_vehicules'] ? (int) $data['nb_vehicules'] : null, $data['date_debut'] ?? null, $data['date_fin'] ?? null, $data['message'] ?? null),
                        fn () => static::essayer($action, fn () => app(GererTransportRegulier::class)->envoyerDevis($t, (int) $data['prix'], $data['nb_vehicules'] ? (int) $data['nb_vehicules'] : null, $data['date_debut'] ?? null, $data['date_fin'] ?? null, $data['message'] ?? null, auth()->user()), 'Devis envoyé au client'))),
                Action::make('demarrer')->label('Démarrer le contrat')->icon('heroicon-o-play')->color('success')
                    ->visible(fn (TransportRegulier $t) => in_array($t->statut, [StatutTransportRegulier::DevisEnvoye, StatutTransportRegulier::Accepte], true))
                    ->modalDescription('Contrat signé : le service démarre et le client est prévenu.')
                    ->fillForm(fn (TransportRegulier $t) => ['date_debut' => $t->date_debut])
                    ->schema([DatePicker::make('date_debut')->label('Date de démarrage')->required()])
                    ->action(fn (TransportRegulier $t, array $data, Action $action) => static::essayer($action, fn () => app(GererTransportRegulier::class)->demarrer($t, auth()->user(), $data['date_debut'] ?? null), 'Contrat démarré')),
                Action::make('affecter')->label('Affecter')->icon('heroicon-o-truck')->color('warning')
                    ->visible(fn (TransportRegulier $t) => ! $t->statut->estFinal())
                    ->modalHeading('Véhicules et chauffeurs du contrat')
                    ->modalDescription('Une ligne par véhicule, avec le nom du circuit. Pensez à vérifier que ces véhicules ne sont pas pris aux mêmes heures par un départ ou un voyage.')
                    ->fillForm(fn (TransportRegulier $t) => ['affectations' => $t->affectations->map(fn ($a) => $a->only(['vehicule_id', 'conducteur_id', 'note']))->all()])
                    ->schema([static::champAffectations(fn () => '', fn () => '', 'Ex. Circuit Yopougon – Plateau')])
                    ->action(fn (TransportRegulier $t, array $data, Action $action) => static::essayer($action, fn () => app(GererTransportRegulier::class)
                        ->affecter($t, array_values($data['affectations'] ?? []), auth()->user()), 'Affectation enregistrée')),
                ActionGroup::make([
                    Action::make('details')->label('Détails')->icon('heroicon-o-eye')
                        ->modalHeading(fn (TransportRegulier $t) => 'Transport régulier '.$t->ref)
                        ->modalContent(fn (TransportRegulier $t) => static::details($t))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                    Action::make('lien')->label('Lien de suivi du client')->icon('heroicon-o-link')
                        ->modalHeading('Lien de suivi du client')
                        ->modalContent(fn (TransportRegulier $t) => static::tableau(['Lien à transmettre' => $t->urlSuivi()]))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                    Action::make('note')->label('Note interne')->icon('heroicon-o-pencil-square')
                        ->fillForm(fn (TransportRegulier $t) => ['note_admin' => $t->note_admin])
                        ->schema([Textarea::make('note_admin')->label('Note (jamais visible par le client)')->rows(4)->maxLength(2000)])
                        ->action(fn (TransportRegulier $t, array $data) => $t->update(['note_admin' => $data['note_admin']])),
                    Action::make('terminer')->label('Terminer le contrat')->icon('heroicon-o-flag')
                        ->visible(fn (TransportRegulier $t) => $t->statut === StatutTransportRegulier::EnCours)
                        ->requiresConfirmation()
                        ->action(fn (TransportRegulier $t, Action $action) => static::essayer($action, fn () => app(GererTransportRegulier::class)->terminer($t, auth()->user()), 'Contrat terminé')),
                    Action::make('annuler')->label('Annuler')->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (TransportRegulier $t) => ! $t->statut->estFinal())
                        ->schema([Textarea::make('motif')->label('Motif (envoyé au client)')->required()->rows(2)->maxLength(500)])
                        ->extraModalFooterActions(ExempleEmail::bouton())
                        ->action(fn (TransportRegulier $t, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments, fn () => GererTransportRegulier::emailAnnulation($t, $data['motif']),
                            fn () => static::essayer($action, fn () => app(GererTransportRegulier::class)->annuler($t, auth()->user(), $data['motif']), 'Demande annulée'))),
                ])->icon('heroicon-m-ellipsis-vertical'),
            ]);
    }

    private static function details(TransportRegulier $t): HtmlString
    {
        return static::tableau([
            'Statut' => $t->statut->getLabel(),
            'Établissement' => $t->etablissement.' ('.$t->libelleType().')',
            'Adresse' => $t->commune_etablissement.($t->adresse_etablissement ? ' · '.$t->adresse_etablissement : ''),
            'Contact' => $t->contact_nom.($t->contact_fonction ? ' ('.$t->contact_fonction.')' : '').' · '.$t->contact_tel.' · '.$t->contact_email,
            'Compte' => $t->user?->email,
            'Effectif' => (string) $t->effectif,
            'Trajets' => $t->libelleService().' · '.$t->libelleJours()
                .($t->heure_arrivee ? ' · arrivée '.$t->heure_arrivee : '').($t->heure_depart ? ' · départ '.$t->heure_depart : ''),
            'Période' => $t->libellePeriode(),
            'Ramassage' => implode(', ', (array) $t->zones),
            'Besoins' => $t->besoins,
            'Prix mensuel' => static::fcfa($t->prix_mensuel),
            'Véhicules prévus' => $t->nb_vehicules ? (string) $t->nb_vehicules : null,
            'Affectation' => $t->affectations->map(fn ($a) => trim(($a->note ? $a->note.' : ' : '').($a->vehicule?->nom ?? '—').' · '.($a->conducteur?->name ?? '—')))->implode("\n"),
            'Message au client' => $t->message_client,
            'Note interne' => $t->note_admin,
            'Motif d’annulation' => $t->motif_annulation,
            'Lien de suivi' => $t->urlSuivi(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTransportsReguliers::route('/')];
    }
}
