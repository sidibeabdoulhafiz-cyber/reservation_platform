<?php

namespace App\Filament\Resources\ReservationsVip;

use App\Actions\Vip\GererReservationVip;
use App\Enums\StatutVip;
use App\Filament\Resources\ReservationsVip\Pages\ManageReservationsVip;
use App\Models\ReservationVip;
use App\Models\User;
use App\Models\Vehicule;
use App\Support\TransportVip;
use BackedEnum;
use App\Support\ExempleEmail;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Réservations de transport privé : acceptation, devis, affectation du véhicule et du chauffeur, suivi des paiements. */
class ReservationVipResource extends Resource
{
    protected static ?string $model = ReservationVip::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $slug = 'reservations-vip';

    protected static ?string $navigationLabel = 'Réservations VIP';

    protected static ?string $modelLabel = 'réservation VIP';

    protected static ?string $pluralModelLabel = 'réservations VIP';

    protected static string|\UnitEnum|null $navigationGroup = 'Transport VIP';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ReservationVip::whereIn('statut', StatutVip::aTraiter())->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Demandes à traiter';
    }

    public static function table(Table $table): Table
    {
        $fcfa = fn (?int $v) => $v ? number_format($v, 0, ',', ' ').' F' : '—';

        return $table
            ->defaultSort('depart_at', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'categorie', 'evenement', 'vehicule', 'conducteur', 'paiements']))
            ->columns([
                TextColumn::make('ref')->label('Référence')->searchable()->copyable()
                    ->description(fn (ReservationVip $r) => $r->contact_nom.' · '.$r->contact_tel),
                TextColumn::make('depart_at')->label('Départ')->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (ReservationVip $r) => $r->aller_retour ? 'Retour '.($r->retour_at?->format('d/m H:i') ?? 'à préciser') : 'Aller simple'),
                TextColumn::make('trajet')->label('Trajet')->state(fn (ReservationVip $r) => $r->commune_depart.' → '.$r->destination)->wrap()
                    ->description(fn (ReservationVip $r) => $r->evenement?->titre),
                TextColumn::make('categorie.nom')->label('Véhicule demandé')
                    ->description(fn (ReservationVip $r) => $r->nb_personnes.' pers.'),
                TextColumn::make('prix_final')->label('Prix')->state(fn (ReservationVip $r) => $r->prix_final ?? $r->prix_estime)
                    ->formatStateUsing(fn ($state, ReservationVip $r) => $r->prix_final ? $fcfa($r->prix_final) : ($r->prix_estime ? '≈ '.$fcfa($r->prix_estime) : 'Devis'))
                    ->description(fn (ReservationVip $r) => ($p = $r->paiements->where('statut', \App\Enums\ReservationStatus::Payee)->sum('montant')) > 0 ? 'Payé '.$fcfa((int) $p) : null),
                TextColumn::make('statut')->badge()->sortable(),
                TextColumn::make('vehicule.nom')->label('Affectation')->placeholder('Non affecté')
                    ->description(fn (ReservationVip $r) => $r->conducteur?->name),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutVip::class)->multiple(),
                SelectFilter::make('categorie_vip_id')->label('Catégorie')->relationship('categorie', 'nom'),
                \Filament\Tables\Filters\Filter::make('a_venir')->label('À venir seulement')->toggle()
                    ->query(fn (Builder $query) => $query->where('depart_at', '>=', now()->subHours(6))),
            ])
            ->recordActions([
                Action::make('accepter')->label('Accepter')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (ReservationVip $r) => in_array($r->statut, [StatutVip::Demande, StatutVip::AttenteConfirmation, StatutVip::DevisEnvoye], true))
                    ->modalHeading('Accepter la demande et demander le paiement')
                    ->modalDescription(fn (ReservationVip $r) => static::dispoTexte($r))
                    ->schema([
                        TextInput::make('prix')->label('Prix pour le client')->integer()->required()->minValue(1000)->suffix('FCFA')
                            ->default(fn (ReservationVip $r) => $r->prix_final ?? $r->prix_estime),
                        Textarea::make('message')->label('Message au client (facultatif)')->rows(2)->maxLength(500),
                    ])
                    ->extraModalFooterActions(ExempleEmail::bouton())
                    ->action(fn (ReservationVip $r, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments, fn () => GererReservationVip::emailAccepte($r, (int) $data['prix'], $data['message'] ?? null),
                        fn () => static::essayer($action, fn () => app(GererReservationVip::class)->confirmer($r, (int) $data['prix'], $data['message'] ?? null, auth()->user()), 'Demande acceptée : le client peut payer'))),
                Action::make('devis')->label('Envoyer un devis')->icon('heroicon-o-document-text')->color('info')
                    ->visible(fn (ReservationVip $r) => in_array($r->statut, [StatutVip::Demande, StatutVip::AttenteConfirmation, StatutVip::DevisEnvoye], true))
                    ->modalDescription(fn (ReservationVip $r) => static::dispoTexte($r))
                    ->schema([
                        TextInput::make('prix')->label('Montant du devis')->integer()->required()->minValue(1000)->suffix('FCFA')
                            ->default(fn (ReservationVip $r) => $r->prix_final ?? $r->prix_estime),
                        Textarea::make('message')->label('Détail du devis (visible par le client)')->rows(3)->maxLength(1000),
                    ])
                    ->extraModalFooterActions(ExempleEmail::bouton())
                    ->action(fn (ReservationVip $r, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments, fn () => GererReservationVip::emailDevis($r, (int) $data['prix'], $data['message'] ?? null),
                        fn () => static::essayer($action, fn () => app(GererReservationVip::class)->envoyerDevis($r, (int) $data['prix'], $data['message'] ?? null, auth()->user()), 'Devis envoyé au client'))),
                Action::make('affecter')->label('Affecter')->icon('heroicon-o-truck')->color('warning')
                    ->visible(fn (ReservationVip $r) => ! $r->statut->estFinal())
                    ->modalHeading('Affecter un véhicule et un chauffeur')
                    ->modalDescription('Les véhicules et chauffeurs déjà pris sur ce créneau (course privée ou départ en car) sont signalés et refusés.')
                    ->fillForm(fn (ReservationVip $r) => ['vehicule_id' => $r->vehicule_id, 'conducteur_id' => $r->conducteur_id])
                    ->schema([
                        Select::make('vehicule_id')->label('Véhicule')->searchable()
                            ->options(fn (ReservationVip $r) => static::optionsVehicules($r))
                            ->helperText(fn (ReservationVip $r) => 'Il faut au moins '.$r->nb_personnes.' places.'),
                        Select::make('conducteur_id')->label('Chauffeur')->searchable()
                            ->options(fn (ReservationVip $r) => static::optionsConducteurs($r)),
                    ])
                    ->action(fn (ReservationVip $r, array $data, Action $action) => static::essayer($action, fn () => app(GererReservationVip::class)->affecter($r, $data['vehicule_id'] ? (int) $data['vehicule_id'] : null, $data['conducteur_id'] ? (int) $data['conducteur_id'] : null, auth()->user()), 'Affectation enregistrée')),
                ActionGroup::make([
                    Action::make('details')->label('Détails')->icon('heroicon-o-eye')
                        ->modalHeading(fn (ReservationVip $r) => 'Transport privé '.$r->ref)
                        ->modalContent(fn (ReservationVip $r) => static::details($r))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                    Action::make('note')->label('Note interne')->icon('heroicon-o-pencil-square')
                        ->fillForm(fn (ReservationVip $r) => ['note_admin' => $r->note_admin])
                        ->schema([Textarea::make('note_admin')->label('Note (jamais visible par le client)')->rows(4)->maxLength(2000)])
                        ->action(fn (ReservationVip $r, array $data) => $r->update(['note_admin' => $data['note_admin']])),
                    Action::make('paiements')->label('Voir les paiements')->icon('heroicon-o-banknotes')
                        ->url(fn (ReservationVip $r) => \App\Filament\Resources\Reservations\ReservationResource::getUrl('index', ['filters' => ['vip' => ['value' => $r->id]]])),
                    Action::make('terminer')->label('Marquer terminée')->icon('heroicon-o-flag')
                        ->visible(fn (ReservationVip $r) => in_array($r->statut, [StatutVip::Confirmee, StatutVip::VehiculeAffecte], true))
                        ->requiresConfirmation()
                        ->action(fn (ReservationVip $r, Action $action) => static::essayer($action, fn () => app(GererReservationVip::class)->terminer($r, auth()->user()), 'Course terminée')),
                    Action::make('annuler')->label('Annuler')->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (ReservationVip $r) => ! $r->statut->estFinal())
                        ->modalDescription(fn (ReservationVip $r) => $r->montantPaye() > 0
                            ? 'Le client a déjà payé '.number_format($r->montantPaye(), 0, ',', ' ').' F : ses paiements passeront dans « Remboursement à faire » (Ventes → Réservations).'
                            : 'Le client est prévenu par e-mail.')
                        ->schema([Textarea::make('motif')->label('Motif (envoyé au client)')->required()->rows(2)->maxLength(500)])
                        ->extraModalFooterActions(ExempleEmail::bouton())
                        ->action(fn (ReservationVip $r, array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments, fn () => GererReservationVip::emailAnnulation($r, $data['motif']),
                            fn () => static::essayer($action, fn () => app(GererReservationVip::class)->annuler($r, auth()->user(), $data['motif']), 'Réservation annulée'))),
                ])->icon('heroicon-m-ellipsis-vertical'),
            ]);
    }

    /** Lance une étape ; une règle non respectée devient un message clair au lieu d'une erreur. */
    private static function essayer(Action $action, \Closure $etape, string $succes): void
    {
        try {
            $etape();
            Notification::make()->success()->title($succes)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Impossible')->body(implode(' ', $e->validator->errors()->all()))->persistent()->send();
            $action->halt();
        }
    }

    private static function dispoTexte(ReservationVip $r): string
    {
        if (! $r->categorie) {
            return '';
        }
        $n = TransportVip::vehiculesDisponibles($r->categorie, $r->debutOccupation(), $r->finOccupation(), $r->nb_personnes, $r->id)->count();

        return $n > 0
            ? $n.' véhicule(s) « '.$r->categorie->nom.' » libre(s) sur ce créneau.'
            : 'Aucun véhicule « '.$r->categorie->nom.' » libre sur ce créneau : vérifiez avant d’accepter.';
    }

    public static function optionsVehicules(ReservationVip $r): array
    {
        return Vehicule::query()->where('actif', true)->where('capacite', '>=', $r->nb_personnes)
            ->orderByRaw('CASE WHEN categorie_vip_id = ? THEN 0 ELSE 1 END', [(int) $r->categorie_vip_id])->orderBy('nom')->get()
            ->mapWithKeys(function (Vehicule $v) use ($r) {
                $conflits = TransportVip::conflitsVehicule($v, $r->debutOccupation(), $r->finOccupation(), $r->id);

                return [$v->id => $v->nom.' · '.$v->capacite.' pl.'.($v->categorie_vip_id === $r->categorie_vip_id ? ' · '.$r->categorie?->nom : '')
                    .($conflits ? ' — OCCUPÉ ('.$conflits[0].')' : ' — libre')];
            })->all();
    }

    public static function optionsConducteurs(ReservationVip $r): array
    {
        return User::query()->where('role', 'conducteur')->where('actif', true)->orderBy('name')->get()
            ->mapWithKeys(function (User $u) use ($r) {
                $conflits = TransportVip::conflitsConducteur($u, $r->debutOccupation(), $r->finOccupation(), $r->id);

                return [$u->id => $u->name.($conflits ? ' — OCCUPÉ ('.$conflits[0].')' : ' — libre')];
            })->all();
    }

    private static function details(ReservationVip $r): HtmlString
    {
        $l = fn (string $k, ?string $v) => $v === null || $v === '' ? '' : '<tr><th style="text-align:left;padding:4px 12px 4px 0;color:#6b7280;font-weight:500;vertical-align:top">'.e($k).'</th><td style="padding:4px 0">'.nl2br(e($v)).'</td></tr>';
        $f = fn (?int $v) => $v ? number_format($v, 0, ',', ' ').' FCFA' : null;

        return new HtmlString('<table style="width:100%;font-size:14px">'
            .$l('Statut', $r->statut->getLabel())
            .$l('Client', $r->contact_nom.' · '.$r->contact_tel.($r->contact_email ? ' · '.$r->contact_email : ''))
            .$l('Compte', $r->user?->email)
            .$l('Événement', $r->evenement?->titre)
            .$l('Départ', $r->depart_at->format('d/m/Y H:i').' · '.$r->commune_depart.($r->adresse_depart ? ' ('.$r->adresse_depart.')' : ''))
            .$l('Destination', $r->destination)
            .$l('Formule', ($r->aller_retour ? 'Aller-retour'.($r->retour_at ? ', retour '.$r->retour_at->format('d/m/Y H:i') : '') : 'Aller simple').($r->heures_dispo ? ' + '.$r->heures_dispo.' h de mise à disposition' : ''))
            .$l('Véhicule demandé', ($r->categorie?->nom ?? '—').' · '.$r->nb_personnes.' personne(s)')
            .$l('Besoins', $r->besoins)
            .$l('Prix estimé', $f($r->prix_estime))
            .$l('Prix final', $f($r->prix_final))
            .$l('Payé', $f($r->montantPaye()) ?? '0 FCFA')
            .$l('Affectation', trim(($r->vehicule?->nom ?? '').' '.($r->conducteur ? '· '.$r->conducteur->name : '')))
            .$l('Message au client', $r->message_client)
            .$l('Note interne', $r->note_admin)
            .$l('Motif d’annulation', $r->motif_annulation)
            .'</table>');
    }

    public static function getPages(): array
    {
        return ['index' => ManageReservationsVip::route('/')];
    }
}
