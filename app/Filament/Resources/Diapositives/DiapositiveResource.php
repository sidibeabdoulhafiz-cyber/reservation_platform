<?php

namespace App\Filament\Resources\Diapositives;

use App\Filament\Resources\Diapositives\Pages\ManageDiapositives;
use App\Models\Diapositive;
use App\Models\Evenement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/** Carrousel de la page d'accueil : diapositives libres ou événements. */
class DiapositiveResource extends Resource
{
    protected static ?string $model = Diapositive::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationLabel = 'Carrousel d’accueil';

    protected static ?string $modelLabel = 'diapositive';

    protected static ?string $pluralModelLabel = 'diapositives';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 2;

    /** Événements publiés à venir (ceux qu'on peut mettre dans le carrousel). */
    public static function evenementsAVenir(): array
    {
        return Evenement::visibles()
            ->where(fn ($w) => $w->whereNull('fin_at')->where('debut_at', '>=', now()->subHours(6))->orWhere('fin_at', '>=', now()))
            ->orderBy('debut_at')->get()
            ->mapWithKeys(fn (Evenement $e) => [$e->id => $e->titre.' · '.$e->debut_at->locale('fr')->translatedFormat('j M Y')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Radio::make('type')->label('Type de diapositive')->inline()->default('evenement')->required()->live()
                ->options(['evenement' => 'Un événement', 'libre' => 'Diapositive libre (annonce, promo…)'])
                ->columnSpanFull(),
            Select::make('evenement_id')->label('Événement')->searchable()
                ->options(fn () => self::evenementsAVenir())
                ->visible(fn (Get $get) => $get('type') === 'evenement')
                ->required(fn (Get $get) => $get('type') === 'evenement')
                ->helperText('Son affiche, son titre, sa date, son lieu et son prix sont repris automatiquement. La diapositive disparaît toute seule après l’événement.')
                ->columnSpanFull(),
            TextInput::make('titre')->label('Titre')->maxLength(120)
                ->required(fn (Get $get) => $get('type') === 'libre')
                ->placeholder(fn (Get $get) => $get('type') === 'evenement' ? 'Vide = titre de l’événement' : 'Ex. Le Festival des Grillades arrive !'),
            TextInput::make('bouton_texte')->label('Texte du bouton')->maxLength(40)
                ->placeholder(fn (Get $get) => $get('type') === 'evenement' ? 'Réserver mon transport' : 'Découvrir'),
            Textarea::make('sous_titre')->label('Texte')->rows(2)->maxLength(220)
                ->placeholder(fn (Get $get) => $get('type') === 'evenement' ? 'Vide = accroche de l’événement, ou son lieu' : 'Une phrase courte.')
                ->columnSpanFull(),
            TextInput::make('bouton_lien')->label('Lien du bouton')->maxLength(255)
                ->placeholder(fn (Get $get) => $get('type') === 'evenement' ? 'Vide = page de l’événement' : '/evenements/… ou https://…')
                ->regex('/^(\/(?!\/)|#|https:\/\/)/')
                ->validationMessages(['regex' => 'Le lien doit commencer par « / » (page du site), « # » ou « https:// ».'])
                ->helperText(fn (Get $get) => $get('type') === 'libre' ? 'Vide = pas de bouton.' : null)
                ->columnSpanFull(),
            FileUpload::make('image_path')->label('Image')
                ->helperText(fn (Get $get) => $get('type') === 'evenement'
                    ? 'Facultatif : vide = l’affiche de l’événement (montrée en entier, sur un fond flouté).'
                    : 'Paysage 1920×1080 conseillé, 5 Mo max. Un dégradé est ajouté à gauche pour la lisibilité du texte.')
                ->image()->disk('public')->directory('carrousel')->visibility('public')->maxSize(5120)
                ->imagePreviewHeight('140')->imageEditor()->imageEditorAspectRatioOptions([null, '16:9', '4:5'])
                ->imageResizeMode('contain')->imageResizeTargetWidth('1920')->imageResizeTargetHeight('1920')->imageResizeUpscale(false)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->columnSpanFull(),
            Section::make('Affichage')->compact()->columns(3)->columnSpanFull()->schema([
                Toggle::make('actif')->label('Affichée')->default(true)->inline(false),
                DateTimePicker::make('debut_at')->label('À partir du')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')
                    ->helperText('Vide = tout de suite.'),
                DateTimePicker::make('fin_at')->label('Jusqu’au')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')
                    ->after('debut_at')->helperText('Vide = sans fin.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('evenement'))
            ->defaultSort('ordre')
            ->reorderable('ordre')
            ->emptyStateHeading('Aucune diapositive')
            ->emptyStateDescription('Ajoutez des événements ou une diapositive libre : elles défileront en haut de la page d’accueil.')
            ->columns([
                ImageColumn::make('apercu')->label('')->state(fn (Diapositive $r) => $r->imageUrl())->imageHeight(54)->imageWidth(96)
                    ->extraImgAttributes(['style' => 'object-fit:cover;border-radius:8px']),
                TextColumn::make('titre')->label('Diapositive')->weight('bold')->wrap()
                    ->state(fn (Diapositive $r) => $r->titreAffiche() ?: '(sans titre)')
                    ->description(fn (Diapositive $r) => $r->type === 'evenement'
                        ? 'Événement · '.($r->evenement?->debut_at?->locale('fr')->translatedFormat('j M Y · H\hi') ?? 'supprimé')
                        : 'Libre'.($r->bouton_lien ? ' · '.$r->bouton_lien : '')),
                TextColumn::make('periode')->label('Période')
                    ->state(fn (Diapositive $r) => ($r->debut_at || $r->fin_at)
                        ? ($r->debut_at?->format('d/m H:i') ?? '…').' → '.($r->fin_at?->format('d/m H:i') ?? '…') : 'Toujours'),
                IconColumn::make('visible')->label('En ligne')->boolean()->alignCenter()
                    ->state(fn (Diapositive $r) => Diapositive::visibles()->whereKey($r->id)->exists())
                    ->tooltip(fn (Diapositive $r) => Diapositive::visibles()->whereKey($r->id)->exists() ? 'Affichée en ce moment' : 'Masquée (désactivée, hors période, ou événement passé / non publié)'),
                ToggleColumn::make('actif')->label('Active'),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir le site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn () => route('home'), shouldOpenInNewTab: true),
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    /** Plusieurs événements d'un coup, ajoutés à la fin du carrousel. */
    public static function ajouterEvenements(): Action
    {
        return Action::make('ajouterEvenements')->label('Ajouter des événements')->icon('heroicon-o-calendar-days')->color('gray')
            ->modalHeading('Ajouter des événements au carrousel')
            ->modalSubmitActionLabel('Ajouter')
            ->schema([
                CheckboxList::make('evenements')->label('Événements publiés à venir')->required()->searchable()->bulkToggleable()
                    ->options(fn () => self::evenementsAVenir())
                    ->disableOptionWhen(fn (string $value) => Diapositive::where('evenement_id', $value)->exists())
                    ->helperText('Les événements grisés sont déjà dans le carrousel.'),
            ])
            ->action(function (array $data) {
                $n = self::ajouter((array) $data['evenements']);
                Notification::make()->success()->title($n.' diapositive'.($n > 1 ? 's' : '').' ajoutée'.($n > 1 ? 's' : ''))->send();
            });
    }

    /** @return int nombre de diapositives créées (un événement déjà présent n'est pas ajouté deux fois) */
    public static function ajouter(array $evenementIds): int
    {
        $ordre = (int) Diapositive::max('ordre');
        $n = 0;
        foreach (Evenement::whereIn('id', $evenementIds)->orderBy('debut_at')->get() as $e) {
            if (! Diapositive::where('evenement_id', $e->id)->exists()) {
                Diapositive::create(['type' => 'evenement', 'evenement_id' => $e->id, 'ordre' => ++$ordre, 'actif' => true]);
                $n++;
            }
        }

        return $n;
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiapositives::route('/')];
    }
}
