<?php

namespace App\Filament\Resources\Vehicules;

use App\Filament\Resources\Vehicules\Pages\ManageVehicules;
use App\Models\Vehicule;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use App\Filament\Support\Dates;
use Filament\Tables\Table;

class VehiculeResource extends Resource
{
    protected static ?string $model = Vehicule::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationLabel = 'Véhicules';

    protected static ?string $modelLabel = 'véhicule';

    protected static ?string $pluralModelLabel = 'véhicules';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->required()->maxLength(100),
            TextInput::make('immatriculation')->unique(ignoreRecord: true),
            TextInput::make('marque_modele')->label('Marque et modèle')->maxLength(80),
            \Filament\Forms\Components\Select::make('conducteur_id')->label('Chauffeur attitré')->relationship('conducteur', 'name', fn ($query) => $query->where('role', 'conducteur'))->searchable()->preload()
                ->helperText('Ce chauffeur peut modifier lui-même ce véhicule depuis son espace.'),
            \Filament\Forms\Components\Select::make('categorie_vip_id')->label('Catégorie de transport privé (facultatif)')
                ->relationship('categorieVip', 'nom')->placeholder('Pas proposé en transport privé')
                ->helperText('Ce véhicule peut alors être affecté aux réservations VIP de cette catégorie.'),
            TextInput::make('capacite')->label('Capacité')->numeric()->minValue(1)->maxValue(80)->required(),
            TextInput::make('chauffeur_nom')->label('Chauffeur'),
            TextInput::make('chauffeur_tel')->label('Téléphone chauffeur')->tel(),
            \Filament\Forms\Components\ColorPicker::make('couleur')->label('Couleur de carrosserie (aide les passagers à reconnaître le car)')->default('#FB7212')->regex('/^#[0-9A-Fa-f]{6}$/'),
            \Filament\Forms\Components\FileUpload::make('photos')->label('Photos du véhicule')
                ->multiple()->reorderable()->appendFiles()->maxFiles(6)
                ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)
                ->imageEditor()->imageEditorAspectRatioOptions([null, '16:10', '4:3', '1:1'])
                ->disk('public')->directory('vehicules')->visibility('public')
                ->panelLayout('grid')->columnSpanFull()
                // Chaque photo est redressée, réduite (1 800 px max) et ré-encodée en JPEG : plus légère, sans position GPS ni données cachées.
                ->saveUploadedFileUsing(fn (\Illuminate\Http\UploadedFile $file) => \App\Support\ImagePropre::stocker($file, 'vehicules', 'public', 'photos'))
                ->helperText('De vraies photos du véhicule : JPG, PNG ou WebP, 10 Mo max chacune, jusqu’à 6. La première est la photo principale montrée aux passagers ; glissez les photos pour changer l’ordre. Sans photo, le site affiche une image 3D du car à la couleur choisie.'),
            \Filament\Forms\Components\Textarea::make('description')->label('Description (confort, climatisation…)')->rows(2)->maxLength(300),
            Toggle::make('actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('photo')->label('')->state(fn (\App\Models\Vehicule $record) => $record->photoUrl())
                    ->imageHeight(44)->imageWidth(70)->extraImgAttributes(['style' => 'object-fit:cover;border-radius:8px']),
                TextColumn::make('nom')->searchable()->sortable(),
                TextColumn::make('immatriculation'),
                \Filament\Tables\Columns\ColorColumn::make('couleur')->label('Couleur'),
                TextColumn::make('capacite')->label('Places'),
                TextColumn::make('categorieVip.nom')->label('Transport privé')->badge()->color('warning')->placeholder('—')->toggleable(),
                TextColumn::make('chauffeur_nom')->label('Chauffeur')->toggleable(),
                ...Dates::colonnes(),
                ToggleColumn::make('actif'),
            ])
            ->filters([Dates::filtrePeriode()])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageVehicules::route('/'),
        ];
    }
}
