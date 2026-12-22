<?php

namespace App\Filament\Resources\Evenements;

use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Forms\Components\Toggle;
use App\Filament\Resources\Evenements\Pages\CreateEvenement;
use App\Filament\Resources\Evenements\Pages\EditEvenement;
use App\Filament\Resources\Evenements\Pages\ListEvenements;
use App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager;
use App\Filament\Resources\Evenements\RelationManagers\TypesBilletsRelationManager;
use App\Models\Evenement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use App\Filament\Support\Dates;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class EvenementResource extends Resource
{
    protected static ?string $model = Evenement::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $navigationLabel = 'Événements';

    protected static ?string $modelLabel = 'événement';

    protected static ?string $pluralModelLabel = 'événements';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Configuration de l’événement')
                ->description('Ce qu’il reste à faire pour ouvrir les réservations.')
                ->schema([
                    Placeholder::make('etat')->hiddenLabel()
                        ->content(fn (?Evenement $record) => static::checklist($record)),
                ])
                ->visibleOn('edit')
                ->collapsible()
                ->columnSpanFull(),
            Section::make('Affiche')
                ->description('Gardée entière. Le crayon permet de la recadrer. JPG, PNG, WebP, 8 Mo max.')->compact()
                ->schema([
                    FileUpload::make('image_path')
                        ->hiddenLabel()
                        ->image()
                        ->disk('public')
                        ->directory('evenements')
                        ->visibility('public')
                        ->maxSize(8192)
                        // Affiche gardée entière, réduite à 1400 px de large au plus ; recadrage facultatif.
                        ->imagePreviewHeight('180')
                        ->imageEditor()
                        ->imageEditorAspectRatioOptions([null, '16:9', '4:5', '1:1'])
                        ->imageResizeMode('contain')
                        ->imageResizeTargetWidth('1400')
                        ->imageResizeTargetHeight('1750')
                        ->imageResizeUpscale(false)
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp']),
                ])
                ->columnSpan(['default' => 'full', 'lg' => 1]),
            Section::make('Informations')
                ->columns(2)
                ->schema([
                    TextInput::make('titre')->label('Titre')->required()->maxLength(150)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state, string $operation) {
                            if ($operation === 'create' || blank($get('slug'))) {
                                $set('slug', Str::slug((string) $state));
                            }
                        }),
                    TextInput::make('slug')->label('Adresse de la page')->prefix('/evenements/')
                        ->required()->unique(ignoreRecord: true)
                        ->helperText('Lien à partager par le promoteur.'),
                    Select::make('categorie')->label('Catégorie')->options(Evenement::CATEGORIES)
                        ->placeholder('Choisir…')
                        ->helperText('Sert au filtre « Concerts, Festivals, Matchs, Sorties » sur le site.'),
                    TextInput::make('accroche')->label('Accroche')->maxLength(160)
                        ->placeholder('Ex. La plus grande soirée rétro de l’année')
                        ->columnSpanFull(),
                    Textarea::make('description')->label('Description')->rows(4)->columnSpanFull(),
                    TextInput::make('lieu')->label('Lieu')->required(),
                    TextInput::make('ville')->label('Ville')->default('Abidjan')->required(),
                    ...\App\Filament\Support\Dates::jourEtHeure('debut_at', 'Début', aide: 'Cette date pré-remplit les départs de l’événement.'),
                    ...\App\Filament\Support\Dates::jourEtHeure('fin_at', 'Fin', obligatoire: false),
                    \Filament\Forms\Components\Repeater::make('jours')->label('Événement sur plusieurs jours (facultatif)')
                        ->simple(\Filament\Forms\Components\DatePicker::make('date')->displayFormat('d/m/Y')->required())
                        ->addActionLabel('Ajouter un jour')->reorderable(false)->maxItems(7)->defaultItems(0)
                        ->helperText('Ex. concert les 25 et 26 décembre : ajoutez les deux dates. Chaque catégorie de billet d’entrée peut alors être liée à un jour (ou valoir pour tous les jours) et les clients choisissent leur jour. Laissez vide pour un événement d’un seul jour.')
                        ->rule(fn () => function (string $attr, $value, \Closure $fail) {
                            $dates = collect($value)->map(fn ($d) => is_array($d) ? ($d['date'] ?? null) : $d)->filter();
                            if ($dates->count() !== $dates->unique()->count()) {
                                $fail('Le même jour est ajouté deux fois.');
                            }
                        })
                        ->columnSpanFull(),
                ])
                ->columnSpan(['default' => 'full', 'lg' => 2]),
            Section::make('Mise en avant')
                ->description('« À la une » place l’événement en haut de la liste du site, avec un badge, quelle que soit sa date de création.')
                ->columns(3)
                ->schema([
                    Toggle::make('a_la_une')->label('À la une')->inline(false)->live(),
                    TextInput::make('position_une')->label('Position')->numeric()->minValue(1)->maxValue(99)
                        ->placeholder('1 = tout en haut')
                        ->visible(fn (Get $get) => (bool) $get('a_la_une'))
                        ->helperText('Vide = après ceux qui ont une position.'),
                    Placeholder::make('carrousel')->label('Carrousel de l’accueil')
                        ->content(fn (?Evenement $record) => $record && $record->diapositives()->exists()
                            ? 'Dans le carrousel. Gérer : Catalogue → Carrousel d’accueil.'
                            : 'Pas dans le carrousel. Bouton « Ajouter au carrousel » dans la liste des événements.'),
                ])
                ->columnSpanFull(),
            Section::make('Visibilité')
                ->description('Un événement privé n’apparaît nulle part sur le site (liste, recherche, carrousel, Google). Seules les personnes qui ont le lien peuvent réserver.')
                ->columns(2)
                ->schema([
                    \Filament\Forms\Components\ToggleButtons::make('visibilite')->label('Visibilité')->inline()->live()
                        ->options(['public' => 'Public', 'prive' => 'Privé (accès par lien)'])
                        ->icons(['public' => 'heroicon-o-globe-alt', 'prive' => 'heroicon-o-lock-closed'])
                        ->colors(['public' => 'success', 'prive' => 'warning'])
                        ->default('public')->required()->columnSpanFull(),
                    Placeholder::make('lien_prive')->label('Lien à transmettre à l’organisateur')
                        ->visible(fn (Get $get) => $get('visibilite') === 'prive')
                        ->content(fn (?Evenement $record) => static::lienPriveHtml($record))
                        ->columnSpanFull(),
                    Toggle::make('lien_actif')->label('Lien actif')->default(true)->inline(false)
                        ->helperText('Désactivé : le lien affiche « page introuvable ». Les réservations déjà payées restent valables.')
                        ->visible(fn (Get $get) => $get('visibilite') === 'prive'),
                    DateTimePicker::make('lien_expire_at')->label('Expiration du lien (facultatif)')->seconds(false)
                        ->helperText('Après cette date, le lien ne fonctionne plus.')
                        ->visible(fn (Get $get) => $get('visibilite') === 'prive'),
                    TextInput::make('code_acces')->label('Code d’accès (facultatif)')->maxLength(60)
                        ->helperText('Protection en plus : le visiteur doit saisir ce code après avoir ouvert le lien. Majuscules et minuscules indifférentes.')
                        ->visible(fn (Get $get) => $get('visibilite') === 'prive'),
                ])
                ->columnSpanFull(),
            Section::make('Publication & communauté')
                ->columns(2)
                ->schema([
                    Select::make('statut')->label('Statut')->options([
                        'brouillon' => 'Brouillon',
                        'publie' => 'Publié',
                        'termine' => 'Terminé',
                        'annule' => 'Annulé',
                    ])->default('brouillon')->required(),
                    TextInput::make('lien_whatsapp')->label('Lien du groupe WhatsApp')
                        ->url()->prefixIcon('heroicon-o-chat-bubble-left-right')
                        ->placeholder('https://chat.whatsapp.com/…')
                        ->helperText('Proposé (facultatif) au passager avec son billet.'),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // À la une d'abord (par position), puis les plus récemment créés.
            ->defaultSort(fn ($query) => $query->orderByDesc('a_la_une')
                ->orderByRaw('CASE WHEN a_la_une = 1 AND position_une IS NOT NULL THEN position_une ELSE 65535 END')
                ->orderByDesc('created_at'))
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->imageHeight(48)->imageWidth(84)
                    ->extraImgAttributes(['style' => 'object-fit:cover;border-radius:8px']),
                TextColumn::make('titre')->searchable()->sortable()
                    ->description(fn (Evenement $record) => $record->lieu.($record->diapositives_count ? ' · dans le carrousel' : '')),
                ToggleColumn::make('a_la_une')->label('À la une')->alignCenter()
                    ->onIcon('heroicon-s-star')->offIcon('heroicon-o-star')->onColor('warning'),
                TextInputColumn::make('position_une')->label('Position')->type('number')->rules(['nullable', 'integer', 'min:1', 'max:99'])
                    ->placeholder('—')->extraInputAttributes(['style' => 'width:4.5rem'])
                    ->disabled(fn (Evenement $record) => ! $record->a_la_une),
                TextColumn::make('debut_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                ...Dates::colonnes(),
                TextColumn::make('categorie')->label('Catégorie')->badge()->color('gray')
                    ->formatStateUsing(fn (?string $state) => Evenement::CATEGORIES[$state] ?? '—')->toggleable(),
                TextColumn::make('visibilite')->label('Visibilité')->badge()
                    ->formatStateUsing(fn (?string $state) => $state === 'prive' ? 'Privé' : 'Public')
                    ->icon(fn (?string $state) => $state === 'prive' ? 'heroicon-o-lock-closed' : 'heroicon-o-globe-alt')
                    ->color(fn (?string $state) => $state === 'prive' ? 'warning' : 'gray')
                    ->description(fn (Evenement $record) => $record->estPrive() ? ($record->lienValide() ? 'lien actif' : 'lien inactif') : null),
                TextColumn::make('departs_count')->label('Départs')->counts('departs'),
                TextColumn::make('statut')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'publie' => 'Publié',
                        'brouillon' => 'Brouillon',
                        'termine' => 'Terminé',
                        'annule' => 'Annulé',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'publie' => 'success',
                        'brouillon' => 'gray',
                        default => 'danger',
                    }),
            ])
            ->modifyQueryUsing(fn ($query) => $query->withCount('diapositives'))
            ->filters([
                Dates::filtrePeriode(),
                \Filament\Tables\Filters\TernaryFilter::make('a_la_une')->label('À la une'),
                \Filament\Tables\Filters\SelectFilter::make('visibilite')->label('Visibilité')->options(['public' => 'Publics', 'prive' => 'Privés']),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir la page')->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (Evenement $record) => $record->urlPublique(), shouldOpenInNewTab: true)
                    ->visible(fn (Evenement $record) => $record->statut === 'publie'),
                Action::make('participants')->label('Participants')->icon('heroicon-o-printer')->color('gray')->tooltip('Imprimer la liste par commune')
                    ->url(fn (Evenement $record) => route('evenements.participants', $record->id), shouldOpenInNewTab: true),
                EditAction::make(),
                \Filament\Actions\ActionGroup::make([
                    Action::make('reservations')->label('Voir les réservations')->icon('heroicon-o-ticket')
                        ->url(fn (Evenement $record) => \App\Filament\Resources\Reservations\ReservationResource::getUrl('index', ['filters' => ['evenement' => ['value' => $record->id]]])),
                    \App\Filament\Resources\Remerciements\RemerciementResource::lien(),
                    ...static::actionsLienPrive(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Réservations, remerciements et lien privé'),
                \Filament\Actions\ActionGroup::make([
                    Action::make('carrouselAjouter')->label('Ajouter au carrousel')->icon('heroicon-o-photo')
                        ->visible(fn (Evenement $record) => $record->statut === 'publie' && ! $record->estPrive() && ! $record->diapositives_count)
                        ->action(function (Evenement $record) {
                            \App\Filament\Resources\Diapositives\DiapositiveResource::ajouter([$record->id]);
                            \Filament\Notifications\Notification::make()->success()->title('Ajouté au carrousel de l’accueil')->send();
                        }),
                    Action::make('carrouselRetirer')->label('Retirer du carrousel')->icon('heroicon-o-photo')->color('danger')
                        ->visible(fn (Evenement $record) => (bool) $record->diapositives_count)
                        ->action(fn (Evenement $record) => $record->diapositives()->delete()),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Mise en avant'),
            ])
            ->toolbarActions([
                \Filament\Actions\BulkAction::make('une')->label('Mettre à la une')->icon('heroicon-o-star')
                    ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => Evenement::whereIn('id', $records->modelKeys())->update(['a_la_une' => true]))
                    ->deselectRecordsAfterCompletion(),
                \Filament\Actions\BulkAction::make('pasUne')->label('Retirer de la une')->icon('heroicon-o-star')->color('gray')
                    ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => Evenement::whereIn('id', $records->modelKeys())->update(['a_la_une' => false, 'position_une' => null]))
                    ->deselectRecordsAfterCompletion(),
                \Filament\Actions\BulkAction::make('carrousel')->label('Ajouter au carrousel')->icon('heroicon-o-photo')->color('gray')
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                        $n = \App\Filament\Resources\Diapositives\DiapositiveResource::ajouter($records->where('statut', 'publie')->where('visibilite', '!=', 'prive')->modelKeys());
                        \Filament\Notifications\Notification::make()->success()->title($n.' ajouté(s) au carrousel')
                            ->body($records->where('statut', '!=', 'publie')->isNotEmpty() ? 'Les brouillons ne sont pas ajoutés : publiez-les d’abord.' : null)->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvenements::route('/'),
            'create' => CreateEvenement::route('/create'),
            'edit' => EditEvenement::route('/{record}/edit'),
        ];
    }

    public static function getRelations(): array
    {
        return [
            DepartsRelationManager::class,
            TypesBilletsRelationManager::class,
        ];
    }

    /** Lien privé avec bouton « Copier » (copie dans le navigateur, rien n'est envoyé au serveur). */
    public static function lienPriveHtml(?Evenement $evt): HtmlString
    {
        if (! $evt?->jeton_acces) {
            return new HtmlString('<span style="color:#6b7280">Le lien sera créé à l’enregistrement.</span>');
        }
        $url = $evt->urlPublique();
        $etat = $evt->lienValide() ? '<span style="color:#12805c;font-weight:600">● Actif</span>'
            : '<span style="color:#b91c1c;font-weight:600">● Inactif</span> <span style="color:#6b7280">('.($evt->statut !== 'publie' ? 'événement non publié' : (! $evt->lien_actif ? 'lien désactivé' : 'lien expiré')).')</span>';

        return new HtmlString('<div x-data="{ copie: false }" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">'
            .'<code style="padding:6px 10px;background:#f3f4f6;border-radius:8px;word-break:break-all">'.e($url).'</code>'
            .'<button type="button" class="fi-btn fi-btn-size-sm fi-color-primary" style="padding:6px 12px;border-radius:8px;background:#0e2a47;color:#fff;font-weight:600" '
            .'x-on:click="navigator.clipboard.writeText('.e(json_encode($url)).'); copie = true; setTimeout(() => copie = false, 2000)" x-text="copie ? \'Lien copié\' : \'Copier le lien\'">Copier le lien</button>'
            .' '.$etat.'</div>');
    }

    /** Actions du lien privé, partagées par la liste et la fiche. */
    public static function actionsLienPrive(): array
    {
        return [
            Action::make('regenererLien')->label('Régénérer le lien')->icon('heroicon-o-arrow-path')->color('warning')
                ->visible(fn (Evenement $record) => $record->estPrive())
                ->requiresConfirmation()
                ->modalDescription('Un nouveau lien est créé : l’ancien ne fonctionnera plus. Transmettez le nouveau à l’organisateur. Les réservations déjà faites ne changent pas.')
                ->action(function (Evenement $record) {
                    $record->regenererLien();
                    \App\Support\Audit::noter('evenement.lien_regenere', 'Lien privé régénéré : '.$record->titre, $record);
                    \Filament\Notifications\Notification::make()->success()->title('Nouveau lien créé')->body($record->urlPublique())->persistent()->send();
                }),
            Action::make('desactiverLien')->label('Désactiver le lien')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn (Evenement $record) => $record->estPrive() && $record->lien_actif)
                ->requiresConfirmation()
                ->modalDescription('Plus personne ne pourra ouvrir la page ni réserver avec ce lien. Les réservations déjà payées restent valables.')
                ->action(function (Evenement $record) {
                    $record->update(['lien_actif' => false]);
                    \App\Support\Audit::noter('evenement.lien_desactive', 'Lien privé désactivé : '.$record->titre, $record);
                    \Filament\Notifications\Notification::make()->success()->title('Lien désactivé')->send();
                }),
            Action::make('activerLien')->label('Réactiver le lien')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Evenement $record) => $record->estPrive() && ! $record->lien_actif)
                ->action(function (Evenement $record) {
                    $record->update(['lien_actif' => true]);
                    \App\Support\Audit::noter('evenement.lien_active', 'Lien privé réactivé : '.$record->titre, $record);
                    \Filament\Notifications\Notification::make()->success()->title('Lien réactivé')->send();
                }),
        ];
    }

    /** Liste de contrôle affichée en haut de la fiche : ce qu'il reste à faire pour vendre. */
    public static function checklist(?Evenement $evt): HtmlString
    {
        if (! $evt) {
            return new HtmlString('');
        }

        $departs = $evt->departs()->withCount(['tarifs' => fn ($q) => $q->where('actif', true)])->get();
        $etapes = [
            ['Affiche ajoutée', (bool) $evt->image_path, 'Recommandé pour la carte et la page.'],
            ['Au moins un départ', $departs->isNotEmpty(), 'Section « Départs et itinéraires » plus bas.'],
            ['Un arrêt actif ou plus sur chaque départ', $departs->isNotEmpty() && $departs->every(fn ($d) => $d->tarifs_count > 0), 'Ajoutez les arrêts dans le départ.'],
            ['Un départ ouvert à la vente', $departs->contains(fn ($d) => $d->statut === 'ouvert' && $d->depart_at?->isFuture()), 'Statut « Ouvert » et date future.'],
            ['Événement publié', $evt->statut === 'publie', 'Bouton « Publier » en haut à droite.'],
            ...($evt->estPrive() ? [['Lien privé actif', $evt->lienValide(), 'Section « Visibilité » : lien actif et non expiré.']] : []),
        ];

        $html = '<ul style="display:grid;gap:6px;margin:0;padding:0;list-style:none">';
        foreach ($etapes as [$libelle, $ok, $aide]) {
            $html .= '<li style="display:flex;gap:8px;align-items:flex-start">'
                .'<span style="flex:none;width:20px;height:20px;border-radius:50%;display:inline-grid;place-items:center;font-size:12px;color:#fff;background:'.($ok ? '#12805c' : '#c9d1dc').'">'.($ok ? '✓' : '').'</span>'
                .'<span><strong>'.e($libelle).'</strong>'.($ok ? '' : ' <span style="color:#6b7280">· '.e($aide).'</span>').'</span></li>';
        }

        return new HtmlString($html.'</ul>');
    }
}
