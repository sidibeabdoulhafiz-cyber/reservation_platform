<?php

namespace App\Filament\Resources\Departs;

use App\Filament\Support\AideFrais;
use App\Filament\Resources\Departs\Pages\ManageDeparts;
use App\Models\Depart;
use App\Models\Vehicule;
use App\Models\Zone;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepartResource extends Resource
{
    protected static ?string $model = Depart::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-right-start-on-rectangle';

    protected static ?string $navigationLabel = 'Départs';

    protected static ?string $modelLabel = 'départ';

    protected static ?string $pluralModelLabel = 'départs';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::champs())->columns(3);
    }

    /**
     * Champs du départ, réutilisés dans la fiche événement (sans le choix de l'événement).
     *
     * @return array<int, mixed>
     */
    /** L'événement du formulaire : celui de la page (onglet Départs d'un événement) ou celui choisi dans la liste. */
    public static function evenementDuFormulaire($livewire, ?Get $get = null): ?\App\Models\Evenement
    {
        if ($livewire && method_exists($livewire, 'getOwnerRecord') && $livewire->getOwnerRecord() instanceof \App\Models\Evenement) {
            return $livewire->getOwnerRecord();
        }
        $id = $get ? $get('evenement_id') : null;

        return $id ? \App\Models\Evenement::find($id) : null;
    }

    public static function champs(bool $avecEvenement = true): array
    {
        return [
            ...($avecEvenement ? [Select::make('evenement_id')->label('Événement')->relationship('evenement', 'titre')->required()->searchable()->preload()
                ->live()
                ->afterStateUpdated(function ($state, Get $get, Set $set) {
                    // Le choix de l'événement pré-remplit la date du départ et du retour.
                    $e = \App\Models\Evenement::find($state);
                    if (! $e?->debut_at) {
                        return;
                    }
                    if (! $get('depart_at_jour')) {
                        $set('depart_at_jour', $e->debut_at->format('Y-m-d'));
                        $set('depart_at_heure', $e->debut_at->copy()->subHours(2)->format('H:i'));
                    }
                    if (! $get('retour_at_jour')) {
                        $set('retour_at_jour', ($e->fin_at ?? $e->debut_at)->format('Y-m-d'));
                    }
                    foreach (['depart_at', 'retour_at'] as $c) {
                        $j = $get($c.'_jour');
                        $h = $get($c.'_heure');
                        $set($c, $j && $h ? substr((string) $j, 0, 10).' '.substr((string) $h, 0, 5).':00' : null);
                    }
                })] : []),
            Select::make('itineraire_source')->label('Partir d’un itinéraire enregistré')
                ->placeholder('Choisir dans la bibliothèque (facultatif)')
                ->options(fn () => \App\Models\Itineraire::actifs()->with('arrets')->orderByDesc('dernier_usage_at')->orderBy('nom')->get()
                    ->mapWithKeys(fn (\App\Models\Itineraire $i) => [$i->id => $i->libelle()]))
                ->searchable()
                ->dehydrated(false)
                ->visible(fn (string $operation) => $operation === 'create')
                ->live()
                ->afterStateUpdated(function ($state, Get $get, Set $set) {
                    $i = \App\Models\Itineraire::find($state);
                    if (! $i) {
                        return;
                    }
                    $set('commune_depart', $i->commune_depart);
                    $set('tarifs', \App\Actions\Itineraires\CreerDepartDepuisItineraire::lignesFormulaire($i, $get('depart_at_heure')));
                })
                ->helperText('Arrêts, prix et points de rendez-vous sont repris : modifiez ce qui change. Un trajet modifié est enregistré comme nouvel itinéraire, l’ancien reste disponible.')
                ->columnSpanFull(),
            TextInput::make('commune_depart')->label('Nom du départ (commune de départ)')->maxLength(80)
                ->datalist(fn () => Zone::query()->where('actif', true)->orderBy('nom')->pluck('nom')->all())
                ->placeholder('ex. Yopougon')
                ->helperText('La commune où le véhicule fait son premier ramassage. C’est le nom que voient les clients. Vide = nom du premier arrêt.'),
            Select::make('vehicule_id')->label('Véhicule')->relationship('vehicule', 'nom', fn ($query) => $query->where('actif', true))
                ->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    $vehicule = Vehicule::find($state);
                    if ($vehicule) {
                        $set('places_total', $vehicule->capacite);
                    }
                }),
            Select::make('conducteur_id')->label('Conducteur')->relationship('conducteur', 'name', fn ($query) => $query->where('role', 'conducteur')->where('actif', true))->searchable()->preload()
                ->helperText('Le conducteur voit ce départ dans son espace (sans aucun montant).'),
            Select::make('controleur_id')->label('Contrôleur à bord')->relationship('controleur', 'name', fn ($query) => $query->where('role', 'controleur')->where('actif', true))->searchable()->preload()->live()
                ->helperText('Son téléphone s’affiche aux passagers de ce départ (bouton « Appeler »). Sans contrôleur : celui du chauffeur.'),
            Select::make('controleur2_id')->label('Deuxième contrôleur à bord')->relationship('controleur2', 'name', fn ($query, Get $get) => $query->where('role', 'controleur')->where('actif', true)->when($get('controleur_id'), fn ($q, $id) => $q->whereKeyNot($id)))->searchable()->preload()
                ->different('controleur_id')->validationMessages(['different' => 'Choisissez une autre personne que le premier contrôleur.'])
                ->helperText('Facultatif. Il voit les mêmes passagers et reçoit les mêmes messages que le premier.'),
            ...\App\Filament\Support\Dates::jourEtHeure('depart_at', 'Départ (aller)',
                jourParDefaut: fn ($livewire, Get $get) => self::evenementDuFormulaire($livewire, $get)?->debut_at?->format('Y-m-d'),
                heureParDefaut: fn ($livewire, Get $get) => self::evenementDuFormulaire($livewire, $get)?->debut_at?->copy()->subHours(2)->format('H:i'),
                aide: 'Date de l’événement pré-remplie. Heure = passage au premier arrêt.'),
            Select::make('retour_apres_min')->label('Retour')->options(Depart::RETOURS)->default(30)->selectablePlaceholder(false)->live()
                ->afterStateHydrated(fn ($component, $state, string $operation) => $component->state($operation === 'create' ? ($state ?? 30) : (int) $state))
                ->helperText('Concerts : choisissez « après la fin », l’heure de fin change souvent.'),
            ...array_map(fn ($c) => $c instanceof \Filament\Forms\Components\Hidden ? $c : $c->visible(fn (Get $get) => ! (int) $get('retour_apres_min')), \App\Filament\Support\Dates::jourEtHeure('retour_at', 'Retour',
                jourParDefaut: fn ($livewire, Get $get) => (($e = self::evenementDuFormulaire($livewire, $get)) ? ($e->fin_at ?? $e->debut_at)?->format('Y-m-d') : null),
                obligatoire: false,
                aide: 'Heure de départ du lieu de l’événement (facultatif).')),
            TextInput::make('places_total')->label('Places totales')->numeric()->minValue(1)->required()
                ->rules([
                    fn (Get $get) => function (string $attribute, $value, $fail) use ($get) {
                        $vehicule = Vehicule::find($get('vehicule_id'));
                        if ($vehicule && (int) $value > $vehicule->capacite) {
                            $fail('Les places totales ne peuvent pas dépasser la capacité du véhicule ('.$vehicule->capacite.').');
                        }
                    },
                ]),
            TextInput::make('max_par_commande')->label('Maximum par commande')->numeric()->minValue(1)->maxValue(100)->default(10)->required()
                ->helperText('Un groupe plus grand que les places restantes est accepté : il vous est demandé d’ajouter un véhicule.'),
            Select::make('statut')->options([
                'ouvert' => 'Ouvert',
                'ferme' => 'Fermé',
                'annule' => 'Annulé',
                'termine' => 'Terminé',
            ])->default('ouvert')->required(),
            Repeater::make('tarifs')
                ->relationship()
                ->label('Itinéraire : arrêts dans l’ordre de passage')
                ->helperText('Une ligne par arrêt, dans l’ordre de passage (flèches pour réordonner). Arrêt introuvable : « + » pour le créer avec son prix. ★ = point de rassemblement principal.')
                ->orderColumn('ordre')
                ->reorderableWithButtons()
                ->compact()
                ->table([
                    TableColumn::make('Arrêt / quartier')->markAsRequired()->width('24%'),
                    TableColumn::make('Prix')->markAsRequired()->width('15%'),
                    TableColumn::make('Heure')->width('11%'),
                    TableColumn::make('Point de rendez-vous')->width('20%'),
                    TableColumn::make('Position GPS')->width('17%'),
                    TableColumn::make('★')->width('5%'),
                    TableColumn::make('Actif')->width('5%'),
                ])
                ->addActionLabel('Ajouter un arrêt')
                ->minItems(1)
                ->schema([
                    Select::make('zone_id')->hiddenLabel()->options(fn () => Zone::query()->where('actif', true)->orderBy('ordre')->orderBy('nom')->pluck('nom', 'id'))
                        ->searchable()
                        ->required()
                        ->createOptionForm([
                            TextInput::make('nom')->label('Nom du quartier / arrêt')->required()->maxLength(80),
                            TextInput::make('prix_defaut')->label('Prix')->numeric()->minValue(0)->suffix('FCFA')
                                ->helperText('Repris sur cette ligne et proposé ensuite pour cet arrêt.'),
                        ])
                        ->createOptionModalHeading('Nouvel arrêt')
                        ->createOptionUsing(fn (array $data): int => Zone::firstOrCreate(
                            ['nom' => \Illuminate\Support\Str::squish($data['nom'])],
                            ['prix_defaut' => (int) ($data['prix_defaut'] ?? 0), 'ordre' => (int) Zone::max('ordre') + 1, 'actif' => true],
                        )->getKey())
                        ->live()
                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                            $zone = Zone::find($state);
                            if ($zone?->prix_defaut && ! $get('prix')) {
                                $set('prix', $zone->prix_defaut);
                            }
                        })
                        ->distinct()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    AideFrais::sur(TextInput::make('prix')->hiddenLabel()->numeric()->minValue(0)->suffix('F')->required(), compact: true),
                    TimePicker::make('heure_ramassage')->hiddenLabel()->seconds(false)
                        // Nouvel arrêt : 10 minutes après le dernier arrêt, ou l'heure du départ pour le premier.
                        ->default(function (Get $get) {
                            $heures = collect($get('../../tarifs') ?? [])->pluck('heure_ramassage')->filter()->map(fn ($h) => substr((string) $h, 0, 5))->sort()->values();
                            if ($heures->isNotEmpty()) {
                                return \Illuminate\Support\Carbon::createFromFormat('H:i', $heures->last())->addMinutes(10)->format('H:i');
                            }

                            return $get('../../depart_at_heure') ?: null;
                        }),
                    TextInput::make('point_rdv')->hiddenLabel()->maxLength(120)->placeholder('ex. devant le zoo'),
                    TextInput::make('gps')->hiddenLabel()->dehydrated(false)->placeholder('5.3456, -4.0123')
                        ->extraInputAttributes(['title' => 'Google Maps : clic droit sur le point, puis cliquez sur les coordonnées pour les copier, et collez-les ici.'])
                        ->afterStateHydrated(fn ($component, Get $get) => $component->state(
                            $get('lat') !== null && $get('lat') !== '' && $get('lng') !== null && $get('lng') !== '' ? self::formatGps($get('lat'), $get('lng')) : null))
                        ->live(onBlur: true)
                        ->afterStateUpdated(function ($state, Set $set) {
                            $p = self::lireGps($state);
                            $set('lat', $p[0] ?? null);
                            $set('lng', $p[1] ?? null);
                        })
                        ->rules([fn () => function (string $attribute, $value, $fail) {
                            if (filled($value) && ! self::lireGps($value)) {
                                $fail('Position non comprise : collez « latitude, longitude » (ex. 5.3456, -4.0123).');
                            }
                        }]),
                    Toggle::make('principal')->hiddenLabel(),
                    Toggle::make('actif')->hiddenLabel()->default(true),
                    \Filament\Forms\Components\Hidden::make('lat'),
                    \Filament\Forms\Components\Hidden::make('lng'),
                ])
                ->columnSpanFull()
                ->required(),
        ];
    }

    /** « 5.3456, -4.0123 », un lien Google Maps (…@5.3456,-4.0123…) ou deux nombres : [lat, lng] ou null. */
    public static function lireGps(?string $texte): ?array
    {
        if (blank($texte)) {
            return null;
        }
        if (! preg_match('/(-?\d{1,2}(?:[.,]\d+)?)\s*[,; ]\s*(-?\d{1,3}(?:[.,]\d+)?)/', str_replace(['@', '°'], ' ', (string) $texte), $m)) {
            return null;
        }
        $lat = (float) str_replace(',', '.', $m[1]);
        $lng = (float) str_replace(',', '.', $m[2]);

        return abs($lat) <= 90 && abs($lng) <= 180 ? [round($lat, 7), round($lng, 7)] : null;
    }

    public static function formatGps($lat, $lng): string
    {
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 7, '.', ''), '0'), '.');

        return $f($lat).', '.$f($lng);
    }

    /** Après chaque création ou modification d'un départ : son trajet rejoint la bibliothèque d'itinéraires. */
    public static function apresEnregistrement(Depart $depart): void
    {
        app(\App\Actions\Itineraires\MemoriserItineraire::class)->depuisDepart($depart);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('depart_at', 'desc')
            ->columns([
                TextColumn::make('commune_depart')->label('Départ')->state(fn (Depart $record) => $record->nom)->weight('bold')->searchable(),
                TextColumn::make('evenement.titre')->label('Événement')->searchable(),
                TextColumn::make('vehicule.nom')->label('Véhicule'),
                TextColumn::make('depart_at')->label('Heure aller')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('retour_at')->label('Retour')->state(fn (Depart $record) => $record->retourTexte('d/m/Y H:i'))->placeholder('—'),
                TextColumn::make('places_reservees')->label('Remplissage')
                    ->formatStateUsing(fn ($state, Depart $record) => $record->places_reservees.' / '.$record->places_total)
                    ->color(fn (Depart $record) => $record->placesRestantes() === 0 ? 'danger' : ($record->placesRestantes() <= 3 ? 'warning' : null)),
                TextColumn::make('tarifs_count')->label('Arrêts')->counts('tarifs'),
                TextColumn::make('statut')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'ouvert' => 'success', 'ferme' => 'warning', default => 'gray'
                    }),
            ])
            ->recordActions([
                \Filament\Actions\Action::make('liste')->label('Liste des passagers')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn ($record) => route('departs.liste', $record), shouldOpenInNewTab: true),
                EditAction::make()->modalWidth('7xl')->after(fn (Depart $record) => self::apresEnregistrement($record)),
                \App\Actions\Departs\CopierDepartsVersJour::actionLigne(),
                \App\Filament\Support\AnnulationDepart::action(),
                \App\Filament\Support\SuppressionDeparts::action(),
            ])
            ->toolbarActions([\App\Filament\Support\RetourDeparts::enMasse(), \App\Filament\Support\FusionDeparts::enMasse(), \App\Filament\Support\SuppressionDeparts::enMasse()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDeparts::route('/'),
        ];
    }
}
