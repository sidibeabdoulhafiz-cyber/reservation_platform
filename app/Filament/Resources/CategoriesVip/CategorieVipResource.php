<?php

namespace App\Filament\Resources\CategoriesVip;

use App\Filament\Resources\CategoriesVip\Pages\ManageCategoriesVip;
use App\Models\CategorieVip;
use App\Models\Evenement;
use App\Models\Promotion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/** Catégories de véhicules du transport privé et leurs tarifs (base, par commune, par événement). */
class CategorieVipResource extends Resource
{
    protected static ?string $model = CategorieVip::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $slug = 'categories-vip';

    protected static ?string $navigationLabel = 'Catégories et tarifs';

    protected static ?string $modelLabel = 'catégorie VIP';

    protected static ?string $pluralModelLabel = 'catégories VIP';

    protected static string|\UnitEnum|null $navigationGroup = 'Transport VIP';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $fcfa = fn (TextInput $c) => $c->integer()->minValue(0)->maxValue(10_000_000)->suffix('FCFA');

        return $schema->columns(2)->components([
            Section::make('Véhicule')->columns(2)->columnSpanFull()->schema([
                TextInput::make('nom')->label('Nom affiché')->required()->maxLength(80)->placeholder('Berline, SUV, Minibus…'),
                TextInput::make('places_max')->label('Passagers maximum')->integer()->minValue(1)->maxValue(60)->required(),
                FileUpload::make('image_path')->label('Image')->image()->disk('public')->directory('vip')->visibility('public')
                    ->maxSize(4096)->imageEditor()->imageEditorAspectRatioOptions(['16:10'])
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->columnSpanFull(),
                Textarea::make('description')->label('Description (confort, climatisation…)')->rows(2)->maxLength(400)->columnSpanFull(),
                Toggle::make('actif')->label('Disponible à la réservation')->default(true),
                TextInput::make('ordre')->label('Ordre d’affichage')->integer()->default(0),
            ]),
            Section::make('Tarifs')->columns(3)->columnSpanFull()
                ->description('Prix pour le véhicule entier, chauffeur et carburant compris. Le tarif le plus précis s’applique : événement + commune, puis commune, puis événement, puis tarif de base.')
                ->schema([
                    ToggleButtons::make('mode_tarif')->label('Mode')->inline()->live()->required()->default('fixe')
                        ->options(['fixe' => 'Tarif affiché', 'devis' => 'Toujours sur devis'])->columnSpanFull(),
                    $fcfa(TextInput::make('tarif_aller_simple')->label('Aller simple (base)'))->visible(fn (Get $get) => $get('mode_tarif') !== 'devis'),
                    $fcfa(TextInput::make('tarif_aller_retour')->label('Aller-retour (base)'))->visible(fn (Get $get) => $get('mode_tarif') !== 'devis')
                        ->helperText('Vide = deux allers simples.'),
                    $fcfa(TextInput::make('tarif_heure')->label('Mise à disposition, par heure'))->visible(fn (Get $get) => $get('mode_tarif') !== 'devis')
                        ->helperText('Vide = option non proposée.'),
                    Repeater::make('tarifs')->relationship()->label('Tarifs particuliers')->visible(fn (Get $get) => $get('mode_tarif') !== 'devis')
                        ->addActionLabel('Ajouter un tarif par commune ou événement')->defaultItems(0)->columns(4)->columnSpanFull()
                        ->schema([
                            Select::make('commune')->label('Commune de départ')->options(fn () => Promotion::communesConnues())->searchable()
                                ->getSearchResultsUsing(fn (string $search) => [$search => $search] + collect(Promotion::communesConnues())->filter(fn ($c) => str_contains(mb_strtolower($c), mb_strtolower($search)))->all())
                                ->placeholder('Toutes'),
                            Select::make('evenement_id')->label('Événement')->placeholder('Tous')->searchable()
                                ->options(fn () => Evenement::query()->where('debut_at', '>=', now()->subDays(2))->orderBy('debut_at')->pluck('titre', 'id')->all()),
                            $fcfa(TextInput::make('aller_simple')->label('Aller simple')),
                            $fcfa(TextInput::make('aller_retour')->label('Aller-retour')),
                        ]),
                ]),
            Section::make('Conditions')->columnSpanFull()->schema([
                Textarea::make('conditions')->label('Conditions tarifaires (affichées au client)')->rows(3)->maxLength(1000)
                    ->placeholder('Ex. Attente gratuite 15 min. Péage inclus. Supplément de nuit après minuit.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordre')
            ->reorderable('ordre')
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->imageHeight(44)->imageWidth(70)
                    ->extraImgAttributes(['style' => 'object-fit:cover;border-radius:8px']),
                TextColumn::make('nom')->searchable()->description(fn (CategorieVip $r) => $r->places_max.' passagers'),
                TextColumn::make('prix')->label('Tarif')->state(fn (CategorieVip $r) => $r->mode_tarif === 'devis' ? 'Sur devis'
                    : ($r->prixDes() ? 'dès '.number_format($r->prixDes(), 0, ',', ' ').' F' : 'À compléter')),
                TextColumn::make('tarifs_count')->label('Tarifs particuliers')->counts('tarifs')->alignCenter(),
                TextColumn::make('vehicules_count')->label('Véhicules')->counts('vehicules')->alignCenter()
                    ->tooltip('Rattachez des véhicules à cette catégorie dans Catalogue → Véhicules.'),
                ToggleColumn::make('actif')->label('Disponible'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategoriesVip::route('/')];
    }
}
