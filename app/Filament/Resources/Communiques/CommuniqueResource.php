<?php

namespace App\Filament\Resources\Communiques;

use App\Filament\Resources\Communiques\Pages\CreateCommunique;
use App\Filament\Resources\Communiques\Pages\ListCommuniques;
use App\Mail\CommuniqueClient;
use App\Models\Communique;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\User;
use App\Support\Alertes;
use App\Support\Audit;
use App\Support\MessagesPrets;
use App\Support\QuotaEmails;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Communiqués par e-mail : informer, s'excuser ou annoncer une nouveauté. */
class CommuniqueResource extends Resource
{
    protected static ?string $model = Communique::class;

    protected static ?string $slug = 'communiques';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Communiqués';

    protected static ?string $modelLabel = 'communiqué';

    protected static ?string $pluralModelLabel = 'communiqués';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 2;

    private const ETATS = ['encours' => ['En cours d’envoi', 'warning'], 'termine' => ['Terminé', 'success'], 'arrete' => ['Arrêté', 'gray']];

    /** Textes proposés selon le type : l'équipe les corrige avant d'envoyer. */
    public const MODELES = [
        'info' => ['Information importante sur votre voyage', "Nous vous informons que …\n\nMerci de votre compréhension."],
        'excuses' => ['Toutes nos excuses', "Nous sommes sincèrement désolés pour …\n\nVoici ce que nous faisons pour que cela ne se reproduise pas : …\n\nMerci de votre patience et de votre confiance."],
        'nouveaute' => ['Du nouveau sur CotaTrans', "Une nouvelle fonctionnalité est disponible : …\n\nVoici comment l’utiliser : …"],
    ];

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    /** @return array<string, mixed> */
    public static function defauts(string $genre): array
    {
        if (MessagesPrets::existe($genre)) {
            return ['genre' => MessagesPrets::genre($genre), 'cible' => MessagesPrets::cible($genre), 'clients' => [], 'notification' => true,
                'circonstance' => $genre, 'raison' => MessagesPrets::RAISONS[0], ...($texte = MessagesPrets::rediger($genre, ['raison' => MessagesPrets::RAISONS[0]])), 'message_pret' => $texte['message']];
        }

        return ['genre' => $genre, 'cible' => $genre === 'nouveaute' ? 'tous' : 'evenement', 'clients' => [], 'notification' => true, 'raison' => MessagesPrets::RAISONS[0],
            'sujet' => self::MODELES[$genre][0], 'message' => self::MODELES[$genre][1],
            'bouton_texte' => $genre === 'nouveaute' ? 'Découvrir' : null, 'bouton_url' => $genre === 'nouveaute' ? url('/') : null];
    }

    /** Communiqué tel que rempli dans le formulaire, pas encore enregistré. */
    public static function brouillon(array $d): Communique
    {
        $c = new Communique(['genre' => 'info', 'cible' => 'evenement', ...array_filter(array_intersect_key($d, array_flip((new Communique)->getFillable())), fn ($v) => $v !== null && $v !== '')]);
        $c->evenement_id = in_array($c->cible, ['evenement', 'depart'], true) ? $c->evenement_id : null;
        $c->depart_id = $c->cible === 'depart' ? $c->depart_id : null;

        return $c;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('À qui')->schema([
                Radio::make('genre')->label('Type de message')->required()->live()->inline()->options(Communique::GENRES)
                    // Un texte déjà écrit par l'équipe n'est jamais remplacé.
                    ->afterStateUpdated(function (string $state, Get $get, Set $set) {
                        if ($get('circonstance')) {
                            $set('circonstance', null);

                            return;
                        }
                        foreach (['sujet' => 0, 'message' => 1] as $champ => $i) {
                            if (blank($get($champ)) || in_array($get($champ), array_column(self::MODELES, $i), true)) {
                                $set($champ, self::MODELES[$state][$i]);
                            }
                        }
                    }),
                Select::make('circonstance')->label('Message prêt à envoyer')->live()->native(false)
                    ->placeholder('J’écris moi-même')
                    ->helperText('Choisissez ce qui se passe : le texte s’écrit tout seul, avec l’événement et les heures.')
                    ->options(fn (Get $get) => MessagesPrets::noms($get('genre') ?: 'info'))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        if (MessagesPrets::existe($state)) {
                            $set('cible', $get('evenement_id') ? $get('cible') : MessagesPrets::cible($state));
                            self::ecrire($get, $set);
                        }
                    }),
                Radio::make('cible')->label('Destinataires')->required()->live()->options(Communique::CIBLES)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::actualiser($get, $set)),
                Select::make('evenement_id')->label('Événement')->required()->searchable()->live()
                    ->visible(fn (Get $get) => in_array($get('cible'), ['evenement', 'depart'], true))
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $set('depart_id', null);
                        $set('ancienne_heure', null);
                        self::actualiser($get, $set);
                    })
                    ->options(fn () => Evenement::whereHas('departs')->orWhereHas('typesBillets')->orderByDesc('debut_at')->limit(200)->get()
                        ->mapWithKeys(fn (Evenement $e) => [$e->id => $e->titre.' · '.$e->debut_at->locale('fr')->translatedFormat('j M Y')])),
                Select::make('depart_id')->label('Car')->required()->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::actualiser($get, $set))
                    ->visible(fn (Get $get) => $get('cible') === 'depart' && $get('evenement_id'))
                    ->options(fn (Get $get) => Depart::with('vehicule', 'tarifs.zone')->where('evenement_id', (int) $get('evenement_id'))->orderBy('depart_at')->get()
                        ->mapWithKeys(fn (Depart $d) => [$d->id => $d->nom.' · '.$d->depart_at->format('d/m H\hi').($d->vehicule ? ' · '.$d->vehicule->nom : '').($d->statut === 'annule' ? ' · annulé' : '')])),
                Select::make('clients')->label('Clients')->multiple()->required()->live()->searchable()
                    ->visible(fn (Get $get) => $get('cible') === 'choix')
                    ->searchPrompt('Écrivez un nom, un e-mail ou un numéro')
                    ->getSearchResultsUsing(fn (string $search) => User::where('actif', true)->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('tel', 'like', '%'.$search.'%'))
                        ->orderBy('name')->limit(30)->get()->mapWithKeys(fn (User $u) => [$u->id => $u->name.' ('.$u->email.')']))
                    ->getOptionLabelsUsing(fn (array $values) => User::whereKey($values)->get()->mapWithKeys(fn (User $u) => [$u->id => $u->name.' ('.$u->email.')'])->all()),
                Placeholder::make('compte')->hiddenLabel()->content(fn (Get $get) => self::compte(self::brouillon([
                    'genre' => $get('genre'), 'cible' => $get('cible'), 'evenement_id' => $get('evenement_id'), 'depart_id' => $get('depart_id'), 'clients' => $get('clients')]))),
            ]),
            Section::make('Précisions')->columns(['default' => 1, 'md' => 2])
                ->description('Elles se placent toutes seules dans le message.')
                ->visible(fn (Get $get) => collect(['ancienne_heure', 'nouvelle_heure', 'nouvelle_date', 'duree', 'ancien_lieu', 'nouveau_lieu', 'raison'])->contains(fn ($c) => MessagesPrets::demande($get('circonstance'), $c)))
                ->schema([
                    self::precision(Select::make('ancienne_heure')->label('Heure prévue au départ')
                        ->options(fn (Get $get) => $get('evenement_id') ? Depart::where('evenement_id', (int) $get('evenement_id'))->when($get('cible') === 'depart' && $get('depart_id'), fn ($q) => $q->whereKey($get('depart_id')))
                            ->orderBy('depart_at')->get()->mapWithKeys(fn (Depart $d) => [$d->depart_at->format('H:i') => $d->depart_at->format('H\hi')])->all() : [])
                        ->helperText('Choisissez d’abord l’événement.')),
                    self::precision(TimePicker::make('nouvelle_heure')->label('Nouvelle heure')->seconds(false)
                        ->helperText('Changez aussi l’heure dans Départs : ce message ne modifie pas les billets.')),
                    self::precision(DatePicker::make('nouvelle_date')->label('Nouvelle date')),
                    self::precision(Select::make('duree')->label('Retard')->options(array_combine($r = ['15 minutes', '30 minutes', '45 minutes', '1 heure', '1 heure 30', '2 heures'], $r))),
                    self::precision(TextInput::make('ancien_lieu')->label('Ancien lieu')->placeholder('Ex. Mairie d’Abobo')->maxLength(80)),
                    self::precision(TextInput::make('nouveau_lieu')->label('Nouveau lieu')->placeholder('Ex. Gare d’Abobo')->maxLength(80)),
                    self::precision(Select::make('raison')->label('Raison')->options(array_combine(MessagesPrets::RAISONS, array_map(\Illuminate\Support\Str::ucfirst(...), MessagesPrets::RAISONS)))),
                ]),
            Section::make('Le message')->schema([
                Hidden::make('message_pret')->dehydrated(false),
                TextInput::make('sujet')->label('Objet et titre de l’e-mail')->required()->maxLength(150)->rule(self::sansBlanc()),
                Textarea::make('message')->label('Votre message')->rows(9)->autosize()->required()->maxLength(4000)->rule(self::sansBlanc())
                    ->helperText('L’e-mail commence par « Bonjour Awa, » avec le prénom de chaque client, et finit par « L’équipe CotaTrans ». Laissez une ligne vide entre deux paragraphes.'),
                TextInput::make('bouton_texte')->label('Texte du bouton (facultatif)')->maxLength(40)->requiredWith('bouton_url'),
                TextInput::make('bouton_url')->label('Lien du bouton')->url()->maxLength(250)->requiredWith('bouton_texte'),
                Toggle::make('notification')->label('Envoyer aussi une notification sur le téléphone')
                    ->helperText(fn () => Alertes::pushDisponible() ? 'Elle ne compte pas dans vos e-mails. Le message apparaît aussi dans la page « Alertes » du client.' : 'Le message apparaîtra dans la page « Alertes » du client.'),
            ])->columns(1),
        ]);
    }

    private static function sansBlanc(): \Closure
    {
        return fn () => function (string $attribute, $value, \Closure $fail) {
            if (str_contains((string) $value, '…')) {
                $fail('Il manque une information : complétez les précisions, ou remplacez les « … » par votre texte.');
            }
        };
    }

    /** Information demandée seulement si le message choisi en a besoin. */
    private static function precision(Field $champ): Field
    {
        return $champ->required()->live(onBlur: $champ instanceof TextInput)
            ->visible(fn (Get $get) => MessagesPrets::demande($get('circonstance'), $champ->getName()))
            ->afterStateUpdated(fn (Get $get, Set $set) => self::ecrire($get, $set));
    }

    /** L'événement ou les destinataires changent : le message suit, sauf si l'équipe l'a corrigé à la main. */
    private static function actualiser(Get $get, Set $set): void
    {
        if (str_contains((string) $get('message').$get('sujet'), '…') || $get('message') === $get('message_pret')) {
            self::ecrire($get, $set);
        }
    }

    private static function ecrire(Get $get, Set $set): void
    {
        if (! MessagesPrets::existe($get('circonstance'))) {
            return;
        }
        $champs = ['evenement_id', 'depart_id', 'ancienne_heure', 'nouvelle_heure', 'nouvelle_date', 'duree', 'ancien_lieu', 'nouveau_lieu', 'raison'];
        $infos = array_combine($champs, array_map(fn ($c) => $get($c), $champs));
        // Un ancien choix d'événement ou de car, devenu invisible, ne doit pas rester dans le texte.
        $infos['evenement_id'] = in_array($get('cible'), ['evenement', 'depart'], true) ? $infos['evenement_id'] : null;
        $infos['depart_id'] = $get('cible') === 'depart' ? $infos['depart_id'] : null;
        $texte = MessagesPrets::rediger($get('circonstance'), $infos);
        foreach ($texte + ['message_pret' => $texte['message']] as $champ => $valeur) {
            $set($champ, $valeur);
        }
    }

    /** « 143 clients recevront ce message… » */
    public static function compte(Communique $c): string
    {
        $n = $c->destinataires()->count();
        if ($n === 0) {
            return 'Aucun client pour le moment.';
        }
        $jour = max(0, QuotaEmails::limite() - QuotaEmails::reserve());
        $aujourdhui = QuotaEmails::pourRemerciements();
        $duree = match (true) {
            $n <= $aujourdhui => ' Tout peut partir aujourd’hui.',
            $jour === 0 => ' Aucun e-mail n’est libre : vérifiez la limite et la réserve dans Réglages.',
            default => ' '.$aujourdhui.' peuvent partir aujourd’hui, puis '.$jour.' par jour : les autres e-mails restent gardés pour les billets et les codes.',
        };

        return $n.' client'.($n > 1 ? 's recevront' : ' recevra').' ce message.'.$duree
            .($c->general() ? ' Ceux qui ne veulent plus ces e-mails ne sont pas comptés.' : '');
    }

    public static function apercuHtml(Communique $c): string
    {
        return (new CommuniqueClient($c, new User(['name' => 'Awa Koné'])))->render();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('20s')
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Aucun communiqué')
            ->emptyStateDescription('Écrivez à vos clients pour les informer, vous excuser ou annoncer une nouveauté.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['evenement', 'depart.tarifs.zone', 'auteur'])
                ->withCount(['envois', 'envois as partis_count' => fn ($q) => $q->whereNotNull('envoye_at'), 'envois as echecs_count' => fn ($q) => $q->whereNull('envoye_at')->where('tentatives', '>=', \App\Models\CommuniqueEnvoi::MAX_TENTATIVES)]))
            ->columns([
                TextColumn::make('sujet')->label('Message')->searchable()->wrap()->weight('bold')
                    ->description(fn (Communique $record) => Communique::GENRES[$record->genre] ?? null),
                TextColumn::make('cible')->label('Destinataires')->wrap()
                    ->formatStateUsing(fn (string $state) => Communique::CIBLES[$state] ?? $state)
                    ->description(fn (Communique $record) => $record->depart ? $record->depart->nom.' · '.$record->evenement?->titre : $record->evenement?->titre),
                TextColumn::make('etat')->label('État')->badge()->state(fn (Communique $record) => $record->etat())
                    ->formatStateUsing(fn (string $state) => self::ETATS[$state][0])->color(fn (string $state) => self::ETATS[$state][1]),
                TextColumn::make('partis')->label('E-mails partis')->state(fn (Communique $record) => $record->partis_count.' sur '.$record->envois_count)
                    ->description(fn (Communique $record) => $record->echecs_count ? $record->echecs_count.' en échec' : null),
                TextColumn::make('created_at')->label('Créé le')->dateTime('d/m/Y H:i')->sortable()->description(fn (Communique $record) => $record->auteur?->name),
            ])
            ->filters([SelectFilter::make('genre')->label('Type')->options(Communique::GENRES)])
            ->recordActions([
                Action::make('voir')->label('Voir')->icon('heroicon-o-eye')->color('gray')->modalHeading('E-mail reçu par le client')
                    ->mountUsing(fn (Communique $record, ListCommuniques $livewire) => $livewire->preparerApercu($record))
                    ->modalContent(fn (ListCommuniques $livewire) => view('filament.apercu-communique', ['html' => $livewire->apercuHtml]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                Action::make('arreter')->label('Arrêter')->icon('heroicon-o-stop')->color('danger')
                    ->visible(fn (Communique $record) => $record->etat() === 'encours')
                    ->requiresConfirmation()->modalDescription('Les e-mails restants ne partiront pas. Ceux déjà partis ne peuvent pas être rappelés.')
                    ->action(function (Communique $record) {
                        $record->update(['arrete_at' => now()]);
                        Audit::noter('communique.arret', 'Communiqué arrêté : '.$record->sujet, $record);
                        Notification::make()->success()->title('Envoi arrêté')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCommuniques::route('/'), 'create' => CreateCommunique::route('/nouveau')];
    }
}
