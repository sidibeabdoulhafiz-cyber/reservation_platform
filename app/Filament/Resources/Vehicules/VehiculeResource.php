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
            \Filament\Forms\Components\Select::make('conducteur_id')->label('Chauffeur attitré')->relationship('conducteur', 'name', fn ($q) => $q->where('role', 'conducteur'))->searchable()->preload()
                ->helperText('Ce chauffeur peut modifier lui-même ce véhicule depuis son espace.'),
            \Filament\Forms\Components\Select::make('categorie_vip_id')->label('Catégorie de transport privé (facultatif)')
                ->relationship('categorieVip', 'nom')->placeholder('Pas proposé en transport privé')
                ->helperText('Ce véhicule peut alors être affecté aux réservations VIP de cette catégorie.'),
            TextInput::make('capacite')->label('Capacité')->numeric()->minValue(1)->maxValue(80)->required(),
            TextInput::make('chauffeur_nom')->label('Chauffeur'),
            TextInput::make('chauffeur_tel')->label('Téléphone chauffeur')->tel(),
            \Filament\Forms\Components\ColorPicker::make('couleur')->label('Couleur de carrosserie (aide les passagers à reconnaître le car)')->default('#FB7212')->regex('/^#[0-9A-Fa-f]{6}$/'),
            \Filament\Forms\Components\FileUpload::make('modele_3d_path')->label('Modèle 3D réel (facultatif, fichier .glb)')
                ->disk('public')->directory('vehicules-3d')->maxSize(15360)
                ->acceptedFileTypes(['model/gltf-binary', 'application/octet-stream'])
                ->rules([fn () => function (string $attr, $value, \Closure $fail) {
                    // Contrôle réel du contenu : un fichier .glb commence toujours par « glTF ».
                    if ($value instanceof \Illuminate\Http\UploadedFile) {
                        $debut = (string) file_get_contents($value->getRealPath(), false, null, 0, 4);
                        if ($debut !== 'glTF' || strtolower($value->getClientOriginalExtension()) !== 'glb') {
                            $fail('Le fichier doit être un modèle 3D au format .glb.');
                        }
                    }
                }])
                ->helperText('Sans fichier, le site affiche une image 3D d’un car à la couleur choisie.'),
            \Filament\Forms\Components\Textarea::make('description')->label('Description (confort, climatisation…)')->rows(2)->maxLength(300),
            Toggle::make('actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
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
