<?php

namespace App\Filament\Resources\Remerciements;

use App\Filament\Resources\Remerciements\Pages\CreateRemerciement;
use App\Filament\Resources\Remerciements\Pages\EditRemerciement;
use App\Filament\Resources\Remerciements\Pages\ListRemerciements;
use App\Filament\Resources\Remerciements\RelationManagers\EnvoisRelationManager;
use App\Filament\Support\Dates;
use App\Models\Campagne;
use App\Models\Evenement;
use App\Support\Alertes;
use App\Support\Audit;
use App\Support\EnvoiRemerciement;
use App\Support\QuotaEmails;
use App\Support\RemerciementsAuto;
use App\Support\Services;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Remerciements et demandes d'avis après un événement, par e-mail ou notification : à tous les clients, à quelques-uns, tout de suite ou programmés. */
class RemerciementResource extends Resource
{
    protected static ?string $model = Campagne::class;

    protected static ?string $slug = 'remerciements';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?string $navigationLabel = 'Remerciements';

    protected static ?string $modelLabel = 'remerciement';

    protected static ?string $pluralModelLabel = 'remerciements';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 2;

    public const ETATS = [
        'programme' => ['Programmé', 'info'], 'encours' => ['En cours d’envoi', 'warning'], 'pause' => ['En pause', 'gray'],
        'termine' => ['Terminé', 'success'], 'arrete' => ['Arrêté', 'gray'],
    ];

    /** Raccourci depuis la fiche d'un événement : ouvre l'onglet avec l'événement déjà choisi. */
    public static function lien(): Action
    {
        return Action::make('remercier')->icon('heroicon-o-heart')->color('gray')
            ->label(fn (Evenement $record) => $record->estTermine() ? 'Remercier les clients' : 'Programmer un remerciement')
            ->visible(fn (Evenement $record) => in_array($record->statut, ['publie', 'termine'], true))
            ->url(fn (Evenement $record) => static::getUrl('create', ['evenement' => $record->id]));
    }

    /** Formulaire prérempli pour un événement. */
    public static function defauts(?Evenement $e): array
    {
        $base = ['evenement_id' => $e?->id, 'canal' => 'deux', 'cible' => 'tous', 'clients' => [], 'services' => array_keys(Services::tous()), 'evenements_a_venir' => true, 'quand' => 'maintenant'];

        return $e ? [...$base,
            'sujet' => mb_substr('Merci d’avoir voyagé avec CotaTrans : '.$e->titre, 0, 150),
            'message' => "Merci d’avoir choisi CotaTrans pour {$e->titre}. Nous espérons que vous avez passé un excellent moment et que votre trajet s’est bien déroulé.\n\nVotre avis nous aide à améliorer chaque trajet : touchez une étoile ci-dessous, cela prend 30 secondes.",
            'push_texte' => EnvoiRemerciement::texteParDefaut($e->titre),
            'quand' => $e->estTermine() ? 'maintenant' : 'programmer',
            'programmee_at' => self::dateConseillee($e),
        ] : $base;
    }

    /** Le lendemain de la fin à 10 h (demain 10 h si l'événement est déjà fini). */
    private static function dateConseillee(Evenement $e): string
    {
        $fin = $e->fin_at ?? $e->debut_at->copy()->addHours(4);

        return ($fin->isPast() ? now() : $fin)->copy()->addDay()->setTime(10, 0)->format('Y-m-d H:i:s');
    }

    public static function form(Schema $schema): Schema
    {
        $prete = fn (?Campagne $record) => (bool) $record?->preparee_at;
        $fini = fn (?Campagne $record) => $record && in_array($record->etat(), ['termine', 'arrete'], true);
        $evt = fn (Get $get) => Evenement::find((int) $get('evenement_id'));

        return $schema->columns(1)->components([
            Section::make('Qui remercier')->columns(1)->hidden($prete)->schema([
                Select::make('evenement_id')->label('Événement')->required()->searchable()->live()
                    ->disabledOn('edit')
                    ->options(fn () => Evenement::whereIn('statut', ['publie', 'termine'])->orderByDesc('debut_at')->get()
                        ->mapWithKeys(fn (Evenement $e) => [$e->id => $e->titre.' · '.$e->debut_at->locale('fr')->translatedFormat('j M Y').($e->estTermine() ? ' · terminé' : ' · à venir')]))
                    ->afterStateUpdated(function ($state, Set $set) {
                        $e = Evenement::find((int) $state);
                        foreach (self::defauts($e) as $champ => $valeur) {
                            $champ !== 'evenement_id' && $set($champ, $valeur);
                        }
                        if ($e) {
                            [$jour, $heure] = explode(' ', self::dateConseillee($e));
                            $set('programmee_at_jour', $jour);
                            $set('programmee_at_heure', substr($heure, 0, 5));
                        }
                    }),
                Radio::make('cible')->label('Clients')->live()->required()->visible(fn (Get $get) => (bool) $get('evenement_id'))
                    ->options([
                        'tous' => 'Tous les clients qui ont payé',
                        'scannes' => 'Seulement ceux dont un billet a été scanné',
                        'choix' => 'Je choisis les clients dans la liste',
                    ]),
                CheckboxList::make('clients')->label('Choisir les clients')->searchable()->bulkToggleable()->columns(2)
                    ->visible(fn (Get $get) => $get('evenement_id') && $get('cible') === 'choix')
                    ->required()->live()
                    ->searchPrompt('Chercher un nom ou un e-mail')->noSearchResultsMessage('Aucun client trouvé')
                    ->options(function (Get $get) use ($evt) {
                        $e = $evt($get);

                        return ! $e ? [] : Campagne::destinataires($e)->orderBy('name')->get(['id', 'name', 'email'])->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->email.')']);
                    }),
                Placeholder::make('compte')->hiddenLabel()->visible(fn (Get $get) => (bool) $get('evenement_id'))
                    ->content(function (Get $get) use ($evt) {
                        $e = $evt($get);
                        if (! $e) {
                            return '';
                        }
                        $c = (new Campagne(['cible' => $get('cible'), 'clients' => (array) $get('clients'), 'canal' => $get('canal') ?: 'deux']))->setRelation('evenement', $e);
                        $n = $c->aRemercier()->count();
                        $push = $get('canal') === 'email' ? null : Campagne::joignables($c->aRemercier())->count();

                        return $n.' client'.($n > 1 ? 's' : '').($e->estTermine() ? ' à remercier' : ' pour le moment : la liste sera refaite au moment de l’envoi')
                            .($push === null ? '' : ', dont '.$push.' avec les notifications activées sur leur téléphone')
                            .'. Ceux déjà remerciés pour cet événement, remboursés ou désinscrits ne sont pas comptés.';
                    }),
            ]),
            Section::make('Comment l’envoyer')->hidden($prete)->schema([
                Radio::make('canal')->hiddenLabel()->required()->live()->options(Campagne::CANAUX)
                    ->descriptions([
                        'deux' => 'Le client reçoit les deux.',
                        'relais' => 'Économise les e-mails Brevo : l’e-mail part seulement chez ceux qui n’ont pas les notifications.',
                        'push' => 'Aucun e-mail utilisé. Seuls les clients qui ont activé les notifications sont touchés.',
                    ])
                    ->disableOptionWhen(fn (string $value) => $value === 'push' && ! Alertes::pushDisponible())
                    ->helperText(fn () => Alertes::pushDisponible() ? null : 'Les notifications ne sont pas encore activées sur ce serveur : seuls les e-mails partiront.'),
            ]),
            Section::make('La notification')->disabled($fini)->collapsible($prete)->collapsed($prete)->visible(fn (Get $get) => $get('canal') !== 'email')->columns(2)->schema([
                Textarea::make('push_texte')->label('Texte de la notification')->rows(4)->required()->maxLength(180)->live(onBlur: true)
                    ->helperText('Court : 2 lignes se lisent sur un téléphone. Le titre « Merci, Awa ! » et l’affiche de l’événement s’ajoutent tout seuls. Un appui ouvre la page d’avis.'),
                Placeholder::make('apercu_push')->label('Aperçu sur le téléphone')
                    ->content(fn (Get $get) => view('filament.apercu-notification', ['texte' => $get('push_texte'), 'image' => $evt($get)?->imageUrl()])),
            ]),
            Section::make('L’e-mail')->disabled($fini)->collapsible($prete)->collapsed($prete)->visible(fn (Get $get) => $get('canal') !== 'push')->schema([
                TextInput::make('sujet')->label('Objet de l’e-mail')->required()->maxLength(150),
                Textarea::make('message')->label('Votre message')->rows(7)->required()->maxLength(3000)
                    ->helperText('L’e-mail commence par « Merci, Awa ! » avec le prénom de chaque client. Les étoiles et le bouton « Donner mon avis » s’ajoutent tout seuls sous votre message.'),
                CheckboxList::make('services')->label('Services à présenter (avec leurs liens)')
                    ->options(fn () => array_map(fn ($s) => $s['titre'], Services::tous()))->columns(2)->bulkToggleable(),
                Toggle::make('evenements_a_venir')->label('Ajouter les prochains événements ouverts à la réservation'),
            ]),
            Section::make('Quand envoyer')->visible(fn (?Campagne $record) => ! $record?->preparee_at && ! $record?->arretee_at)->schema([
                Radio::make('quand')->hiddenLabel()->required()->live()->visibleOn('create')
                    ->options([
                        'maintenant' => 'Maintenant',
                        'programmer' => 'À une date choisie',
                        'manuel' => 'Un par un : je clique moi-même « Envoyer » pour chaque client',
                    ])
                    ->descriptions(['maintenant' => 'Départ par petits groupes toutes les 5 minutes, sans toucher aux e-mails gardés pour les billets.'])
                    ->disableOptionWhen(fn (string $value, Get $get) => $value !== 'programmer' && ($e = $evt($get)) && ! $e->estTermine())
                    ->helperText(fn (Get $get) => ($e = $evt($get)) && ! $e->estTermine() ? 'L’événement n’est pas fini : seule la programmation est possible.' : null),
                Group::make(Dates::jourEtHeure('programmee_at', 'Envoi'))->columns(2)
                    ->visible(fn (Get $get, string $operation) => $operation === 'edit' || $get('quand') === 'programmer'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Aucun remerciement')
            ->emptyStateDescription('Choisissez un événement terminé pour remercier ses clients, ou un événement à venir pour programmer l’envoi.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('evenement')->withCount(['envois', 'envois as partis_count' => fn ($q) => $q->whereNotNull('envoye_at')])->withCount('avis')->withAvg('avis', 'note'))
            ->columns([
                TextColumn::make('evenement.titre')->label('Événement')->searchable()->wrap()
                    ->description(fn (Campagne $record) => $record->evenement?->debut_at?->locale('fr')->translatedFormat('j F Y')),
                TextColumn::make('etat')->label('État')->badge()->state(fn (Campagne $record) => $record->etat())
                    ->formatStateUsing(fn (string $state) => self::ETATS[$state][0])->color(fn (string $state) => self::ETATS[$state][1])
                    ->description(fn (Campagne $record) => (Campagne::CANAUX[$record->canal] ?? '').($record->automatique ? ' · automatique' : '')),
                TextColumn::make('progression')->label('Partis')
                    ->state(fn (Campagne $record) => $record->preparee_at ? $record->partis_count.' sur '.$record->envois_count : '—'),
                TextColumn::make('avis_recus')->label('Avis reçus')
                    ->state(fn (Campagne $record) => $record->avis_count ? $record->avis_count.' · '.number_format((float) $record->avis_avg_note, 1, ',', ' ').' ★' : null)->placeholder('—'),
                TextColumn::make('programmee_at')->label('Programmé pour')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label('Créé le')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('evenement_id')->label('Événement')->relationship('evenement', 'titre')->searchable()->preload(),
            ])
            ->recordActions([
                EditAction::make()->label('Ouvrir')->icon('heroicon-o-eye'),
                ...self::commandes(),
            ]);
    }

    /** Pause, reprise et arrêt d'un remerciement (liste et fiche). @return list<Action> */
    public static function commandes(): array
    {
        return [
            Action::make('pause')->label('Mettre en pause')->icon('heroicon-o-pause')->color('gray')
                ->visible(fn (Campagne $record) => $record->etat() === 'encours')
                ->action(fn (Campagne $record) => $record->update(['pausee_at' => now()])),
            Action::make('reprendre')->label('Envoyer automatiquement')->icon('heroicon-o-play')
                ->visible(fn (Campagne $record) => $record->etat() === 'pause')
                ->action(fn (Campagne $record) => $record->update(['pausee_at' => null])),
            Action::make('arreter')->label(fn (Campagne $record) => $record->etat() === 'programme' ? 'Annuler l’envoi' : 'Arrêter')
                ->icon('heroicon-o-stop')->color('gray')
                ->visible(fn (Campagne $record) => in_array($record->etat(), ['programme', 'encours', 'pause'], true))
                ->requiresConfirmation()
                ->modalDescription('Les envois restants ne partiront pas. Ceux déjà partis ne peuvent pas être rappelés. Vous pourrez créer un nouveau remerciement pour les autres clients.')
                ->action(function (Campagne $record) {
                    $record->arreter();
                    Audit::noter('campagne.arret', 'Remerciements arrêtés : '.$record->evenement?->titre, $record->evenement);
                    Notification::make()->success()->title('Envoi arrêté')->send();
                }),
        ];
    }

    /** Suspend ou relance TOUS les remerciements d'un clic, quand les e-mails importants passent d'abord. */
    public static function pauseGenerale(): Action
    {
        return Action::make('pauseGenerale')->color('gray')
            ->label(fn () => QuotaEmails::enPause() ? 'Reprendre les envois' : 'Tout mettre en pause')
            ->icon(fn () => QuotaEmails::enPause() ? 'heroicon-o-play' : 'heroicon-o-pause')
            ->action(function () {
                $pause = ! QuotaEmails::enPause();
                \App\Models\Setting::set('remerciements_pause', $pause ? '1' : '0');
                Notification::make()->success()->title($pause ? 'Remerciements en pause' : 'Les remerciements reprennent')
                    ->body($pause ? 'Aucun ne partira tout seul. Les billets, codes et rappels partent toujours.' : null)->send();
            });
    }

    /** Demandes d'avis créées toutes seules à la fin de chaque événement. */
    public static function automatiser(): Action
    {
        return Action::make('automatiser')->icon('heroicon-o-bolt')->color('gray')
            ->label(fn () => RemerciementsAuto::actif() ? 'Automatique : activé' : 'Automatiser')
            ->modalHeading('Remercier automatiquement')
            ->modalDescription('À la fin de chaque événement, un remerciement avec demande d’avis se programme tout seul. Il apparaît dans cette liste : vous pouvez encore le corriger ou l’annuler.')
            ->modalSubmitActionLabel('Enregistrer')
            ->fillForm(fn () => ['actif' => RemerciementsAuto::actif(), 'canal' => RemerciementsAuto::canal(), 'moment' => RemerciementsAuto::moment()])
            ->schema([
                Toggle::make('actif')->label('Activer pour tous les prochains événements'),
                Radio::make('canal')->label('Envoyer par')->options(Campagne::CANAUX)->required(),
                Select::make('moment')->label('Quand')->options(RemerciementsAuto::MOMENTS)->required()->native(false),
            ])
            ->action(function (array $data) {
                RemerciementsAuto::regler((bool) $data['actif'], $data['canal'], $data['moment']);
                Audit::noter('campagne.automatique', $data['actif'] ? 'Remerciements automatiques activés' : 'Remerciements automatiques désactivés');
                Notification::make()->success()->title($data['actif'] ? 'Remerciements automatiques activés' : 'Remerciements automatiques désactivés')
                    ->body($data['actif'] ? Campagne::CANAUX[$data['canal']].', '.mb_strtolower(RemerciementsAuto::MOMENTS[$data['moment']]).'.' : null)->send();
            });
    }

    public static function getRelations(): array
    {
        return [EnvoisRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRemerciements::route('/'),
            'create' => CreateRemerciement::route('/nouveau'),
            'edit' => EditRemerciement::route('/{record}'),
        ];
    }
}
