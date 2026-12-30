<?php

namespace App\Filament\Resources\VoyagesGroupe;

use App\Actions\Groupes\GererVoyageGroupe;
use App\Enums\ReservationStatus;
use App\Enums\StatutVoyageGroupe;
use App\Filament\Concerns\GereDossiersTransport;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\VoyagesGroupe\Pages\ManageVoyagesGroupe;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\VoyageGroupe;
use App\Support\TransportVip;
use BackedEnum;
use App\Support\ExempleEmail;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** Voyages de groupe de ville en ville : devis, confirmation, affectation des véhicules et chauffeurs, paiements. */
class VoyageGroupeResource extends Resource
{
    use GereDossiersTransport;

    protected static ?string $model = VoyageGroupe::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $slug = 'voyages-groupe';

    protected static ?string $navigationLabel = 'Voyages de groupe';

    protected static ?string $modelLabel = 'voyage de groupe';

    protected static ?string $pluralModelLabel = 'voyages de groupe';

    protected static string|\UnitEnum|null $navigationGroup = 'Groupes et contrats';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = VoyageGroupe::where('statut', StatutVoyageGroupe::Demande->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Demandes à chiffrer';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('aller_at', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'affectations.vehicule', 'affectations.conducteur', 'paiements']))
            ->columns([
                TextColumn::make('ref')->label('Référence')->searchable()->copyable()
                    ->description(fn (VoyageGroupe $g) => $g->contact_nom.' · '.$g->contact_tel),
                TextColumn::make('aller_at')->label('Aller')->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (VoyageGroupe $g) => $g->aller_retour ? 'Retour '.($g->retour_at?->format('d/m H:i') ?? 'à préciser') : 'Aller simple'),
                TextColumn::make('trajet')->label('Trajet')->state(fn (VoyageGroupe $g) => $g->ville_depart.' → '.$g->ville_arrivee)->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $w) => $w->where('ville_depart', 'like', "%{$search}%")->orWhere('ville_arrivee', 'like', "%{$search}%")->orWhere('contact_nom', 'like', "%{$search}%")))
                    ->description(fn (VoyageGroupe $g) => $g->organisation ?? $g->libelleMotif()),
                TextColumn::make('nb_personnes')->label('Personnes')->sortable()
                    ->description(fn (VoyageGroupe $g) => $g->nb_vehicules ? $g->nb_vehicules.' véhicule(s)' : null),
                TextColumn::make('prix_final')->label('Prix')
                    ->formatStateUsing(fn ($state) => static::fcfa((int) $state) ?? 'À chiffrer')->placeholder('À chiffrer')
                    ->description(fn (VoyageGroupe $g) => ($p = $g->paiements->where('statut', ReservationStatus::Payee)->sum('montant')) > 0 ? 'Payé '.static::fcfa((int) $p) : null),
                TextColumn::make('statut')->badge()->sortable(),
                TextColumn::make('affectation')->label('Affectation')->placeholder('Non affecté')
                    ->state(fn (VoyageGroupe $g) => $g->affectations->map(fn ($a) => $a->vehicule?->nom)->filter()->implode(', ') ?: null)
                    ->description(fn (VoyageGroupe $g) => $g->affectations->map(fn ($a) => $a->conducteur?->name)->filter()->implode(', ') ?: null),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutVoyageGroupe::class)->multiple(),
                Filter::make('a_venir')->label('À venir seulement')->toggle()
                    ->query(fn (Builder $query) => $query->where('aller_at', '>=', now()->subHours(12))),
            ])
            ->recordActions([
                Action::make('devis')->label('Envoyer un devis')->icon('heroicon-o-document-text')->color('info')
                    ->visible(fn (VoyageGroupe $g) => in_array($g->statut, [StatutVoyageGroupe::Demande, StatutVoyageGroupe::DevisEnvoye, StatutVoyageGroupe::AttentePaiement], true) && $g->montantPaye() === 0)
                    ->modalDescription(fn (VoyageGroupe $g) => $g->trajet().' · '.$g->nb_personnes.' personnes · '.$g->aller_at->format('d/m/Y H:i'))
                    ->fillForm(fn (VoyageGroupe $g) => ['prix' => $g->prix_final, 'nb_vehicules' => $g->nb_vehicules, 'message' => $g->message_client])
                    ->schema([
                        TextInput::make('prix')->label('Montant du devis')->integer()->required()->minValue(1000)->suffix('FCFA'),
                        TextInput::make('nb_vehicules')->label('Nombre de véhicules')->integer()->minValue(1)->maxValue(50),
                        Textarea::make('message')->label('Détail du devis (visible par le client)')->rows(3)->maxLength(1000)
                            ->placeholder('Ex. 1 car de 70 places climatisé, péage et carburant compris, chauffeur nourri par le groupe.'),
                    ])
                    ->extraModalFooterActions(ExempleEmail::bouton())
                    ->action(fn (VoyageGroupe $g, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments,
                        fn () => GererVoyageGroupe::emailDevis($g, (int) $data['prix'], $data['nb_vehicules'] ? (int) $data['nb_vehicules'] : null, $data['message'] ?? null),
                        fn () => static::essayer($action, fn () => app(GererVoyageGroupe::class)
                            ->envoyerDevis($g, (int) $data['prix'], $data['nb_vehicules'] ? (int) $data['nb_vehicules'] : null, $data['message'] ?? null, auth()->user()), 'Devis envoyé au client'))),
                Action::make('affecter')->label('Affecter')->icon('heroicon-o-truck')->color('warning')
                    ->visible(fn (VoyageGroupe $g) => ! $g->statut->estFinal())
                    ->modalHeading('Véhicules et chauffeurs du voyage')
                    ->modalDescription(fn (VoyageGroupe $g) => 'Il faut au moins '.$g->nb_personnes.' places au total. Les véhicules et chauffeurs déjà pris sur ce créneau (car, transport privé, autre groupe) sont signalés et refusés.')
                    ->fillForm(fn (VoyageGroupe $g) => ['affectations' => $g->affectations->map(fn ($a) => $a->only(['vehicule_id', 'conducteur_id', 'note']))->all()])
                    ->schema(fn (VoyageGroupe $g) => [static::champAffectations(
                        fn (Vehicule $v) => ($c = TransportVip::conflitsVehicule($v, $g->debutOccupation(), $g->finOccupation(), null, $g->id)) ? ' — OCCUPÉ ('.$c[0].')' : ' — libre',
                        fn (User $u) => ($c = TransportVip::conflitsConducteur($u, $g->debutOccupation(), $g->finOccupation(), null, $g->id)) ? ' — OCCUPÉ ('.$c[0].')' : ' — libre',
                        'Ex. Car n°1',
                    )])
                    ->action(fn (VoyageGroupe $g, array $data, Action $action) => static::essayer($action, fn () => app(GererVoyageGroupe::class)
                        ->affecter($g, array_values($data['affectations'] ?? []), auth()->user()), 'Affectation enregistrée')),
                ActionGroup::make([
                    Action::make('details')->label('Détails')->icon('heroicon-o-eye')
                        ->modalHeading(fn (VoyageGroupe $g) => 'Voyage de groupe '.$g->ref)
                        ->modalContent(fn (VoyageGroupe $g) => static::details($g))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                    Action::make('confirmer')->label('Confirmer (réglé hors ligne)')->icon('heroicon-o-check-badge')->color('success')
                        ->visible(fn (VoyageGroupe $g) => in_array($g->statut, [StatutVoyageGroupe::DevisEnvoye, StatutVoyageGroupe::AttentePaiement], true))
                        ->modalDescription('À utiliser quand le client a réglé par virement, espèces ou bon de commande. Le client est prévenu.')
                        ->schema([Textarea::make('note')->label('Mode de règlement / remarque (interne)')->rows(2)->maxLength(300)])
                        ->action(fn (VoyageGroupe $g, array $data, Action $action) => static::essayer($action, fn () => app(GererVoyageGroupe::class)->confirmer($g, auth()->user(), $data['note'] ?? null), 'Voyage confirmé')),
                    Action::make('lien')->label('Lien de suivi du client')->icon('heroicon-o-link')
                        ->modalHeading('Lien de suivi du client')
                        ->modalContent(fn (VoyageGroupe $g) => static::tableau(['Lien à transmettre' => $g->urlSuivi()]))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                    Action::make('note')->label('Note interne')->icon('heroicon-o-pencil-square')
                        ->fillForm(fn (VoyageGroupe $g) => ['note_admin' => $g->note_admin])
                        ->schema([Textarea::make('note_admin')->label('Note (jamais visible par le client)')->rows(4)->maxLength(2000)])
                        ->action(fn (VoyageGroupe $g, array $data) => $g->update(['note_admin' => $data['note_admin']])),
                    Action::make('paiements')->label('Voir les paiements')->icon('heroicon-o-banknotes')
                        ->url(fn (VoyageGroupe $g) => ReservationResource::getUrl('index', ['filters' => ['groupe' => ['value' => $g->id]]])),
                    Action::make('terminer')->label('Marquer terminé')->icon('heroicon-o-flag')
                        ->visible(fn (VoyageGroupe $g) => $g->statut === StatutVoyageGroupe::Confirme)
                        ->requiresConfirmation()
                        ->action(fn (VoyageGroupe $g, Action $action) => static::essayer($action, fn () => app(GererVoyageGroupe::class)->terminer($g, auth()->user()), 'Voyage terminé')),
                    Action::make('annuler')->label('Annuler')->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (VoyageGroupe $g) => ! $g->statut->estFinal())
                        ->modalDescription(fn (VoyageGroupe $g) => $g->montantPaye() > 0
                            ? 'Le client a déjà payé '.static::fcfa($g->montantPaye()).' : ses paiements passeront dans « Remboursement à faire ».'
                            : 'Le client est prévenu par e-mail.')
                        ->schema([Textarea::make('motif')->label('Motif (envoyé au client)')->required()->rows(2)->maxLength(500)])
                        ->extraModalFooterActions(ExempleEmail::bouton())
                        ->action(fn (VoyageGroupe $g, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments, fn () => GererVoyageGroupe::emailAnnulation($g, $data['motif']),
                            fn () => static::essayer($action, fn () => app(GererVoyageGroupe::class)->annuler($g, auth()->user(), $data['motif']), 'Voyage annulé'))),
                ])->icon('heroicon-m-ellipsis-vertical'),
            ]);
    }

    private static function details(VoyageGroupe $g): HtmlString
    {
        return static::tableau([
            'Statut' => $g->statut->getLabel(),
            'Client' => $g->contact_nom.' · '.$g->contact_tel.($g->contact_email ? ' · '.$g->contact_email : ''),
            'Organisation' => $g->organisation,
            'Compte' => $g->user?->email,
            'Occasion' => $g->libelleMotif(),
            'Aller' => $g->aller_at->format('d/m/Y H:i').' · '.$g->ville_depart.($g->lieu_depart ? ' ('.$g->lieu_depart.')' : ''),
            'Destination' => $g->ville_arrivee.($g->lieu_arrivee ? ' ('.$g->lieu_arrivee.')' : ''),
            'Retour' => $g->aller_retour ? ($g->retour_at?->format('d/m/Y H:i') ?? 'à préciser') : 'Aller simple',
            'Personnes' => (string) $g->nb_personnes,
            'Besoins' => $g->besoins,
            'Prix' => static::fcfa($g->prix_final),
            'Payé' => static::fcfa($g->montantPaye()) ?? '0 FCFA',
            'Affectation' => $g->affectations->map(fn ($a) => trim(($a->vehicule?->nom ?? '—').' · '.($a->conducteur?->name ?? '—').($a->note ? ' · '.$a->note : '')))->implode("\n"),
            'Message au client' => $g->message_client,
            'Note interne' => $g->note_admin,
            'Motif d’annulation' => $g->motif_annulation,
            'Lien de suivi' => $g->urlSuivi(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageVoyagesGroupe::route('/')];
    }
}
