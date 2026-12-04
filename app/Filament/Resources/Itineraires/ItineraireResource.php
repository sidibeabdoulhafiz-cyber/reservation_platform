<?php

namespace App\Filament\Resources\Itineraires;

use App\Actions\Itineraires\CreerDepartDepuisItineraire;
use App\Filament\Resources\Itineraires\Pages\ManageItineraires;
use App\Models\Evenement;
use App\Models\Itineraire;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/** Bibliothèque des trajets réutilisables (remplie automatiquement à l'enregistrement des départs). */
class ItineraireResource extends Resource
{
    protected static ?string $model = Itineraire::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationLabel = 'Itinéraires';

    protected static ?string $modelLabel = 'itinéraire';

    protected static ?string $pluralModelLabel = 'itinéraires';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->label('Nom')->required()->maxLength(150)
                ->helperText('Le nom que vous verrez en ajoutant des départs. Les clients voient le nom du départ (commune).'),
            Toggle::make('actif')->label('Proposé dans la bibliothèque')
                ->helperText('Désactivé : il n’est plus proposé, les départs existants ne changent pas.'),
            Text::make(fn (?Itineraire $record) => new HtmlString($record ? self::detail($record) : ''))->columnSpanFull(),
        ]);
    }

    /** Tableau des arrêts (lecture seule : pour changer un trajet, modifiez un départ, une variante sera créée). */
    public static function detail(Itineraire $i): string
    {
        $lignes = $i->arrets()->with('zone')->get()->map(fn ($a, $k) => '<tr><td style="opacity:.6;padding:.2rem .5rem">'.($k + 1).'</td><td style="padding:.2rem .5rem">'.e($a->zone?->nom)
            .($a->principal ? ' ★' : '').'</td><td style="padding:.2rem .5rem;white-space:nowrap">'.number_format($a->prix, 0, ',', ' ').' F</td><td style="padding:.2rem .5rem;white-space:nowrap">'
            .($a->decalage_min !== null ? '+'.$a->decalage_min.' min' : '—').'</td><td style="padding:.2rem .5rem;opacity:.8">'.e($a->point_rdv ?? '').'</td></tr>')->implode('');

        return '<table style="width:100%;font-size:.85rem;border-collapse:collapse"><thead><tr style="text-align:left;opacity:.65;font-size:.75rem">'
            .'<th></th><th style="padding:.2rem .5rem">Arrêt</th><th style="padding:.2rem .5rem">Prix</th><th style="padding:.2rem .5rem">Après le 1er arrêt</th><th style="padding:.2rem .5rem">Point de rendez-vous</th></tr></thead><tbody>'
            .$lignes.'</tbody></table><p style="font-size:.75rem;opacity:.7;margin-top:.4rem">Pour changer les arrêts ou les prix : modifiez un départ qui l’utilise. Le trajet modifié est enregistré comme nouvelle variante.</p>';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('arrets.zone')->withCount('arrets'))
            ->defaultSort('dernier_usage_at', 'desc')
            ->emptyStateHeading('Bibliothèque vide pour le moment')
            ->emptyStateDescription('Elle se remplit toute seule à chaque départ enregistré. Vous pouvez aussi importer une image, un PDF ou un texte.')
            ->columns([
                TextColumn::make('nom')->label('Itinéraire')->weight('bold')->searchable()->wrap()
                    ->description(fn (Itineraire $r) => $r->parcours(6)),
                TextColumn::make('arrets_count')->label('Arrêts')->alignCenter(),
                TextColumn::make('prix')->label('Prix')->state(fn (Itineraire $r) => $r->fourchettePrix()),
                TextColumn::make('utilisations')->label('Utilisé')->suffix(' fois')->sortable()->alignCenter(),
                TextColumn::make('dernier_usage_at')->label('Dernier usage')->since()->sortable()->placeholder('—'),
                ToggleColumn::make('actif')->label('Proposé'),
            ])
            ->filters([TernaryFilter::make('actif')->label('Proposés')->default(true)])
            ->recordActions([
                EditAction::make()->label('Voir')->modalWidth('3xl'),
                DeleteAction::make()->modalDescription('Les départs déjà créés ne changent pas ; ils ne seront simplement plus liés à cet itinéraire.'),
            ])
            ->toolbarActions([
                BulkAction::make('ajouterEvenement')->label('Ajouter à un événement')->icon('heroicon-o-plus-circle')
                    ->schema([
                        Select::make('evenement_id')->label('Événement')->required()->searchable()
                            ->options(fn () => Evenement::query()->where('debut_at', '>=', now()->subDay())->orderBy('debut_at')->get()
                                ->mapWithKeys(fn (Evenement $e) => [$e->id => $e->titre.' · '.$e->debut_at?->translatedFormat('j M Y')])),
                        TimePicker::make('heure')->label('Heure au 1er arrêt')->seconds(false)->required()
                            ->helperText('Le jour de l’événement. Les autres arrêts suivent avec les écarts enregistrés.'),
                    ])
                    ->action(function (Collection $records, array $data) {
                        $e = Evenement::findOrFail($data['evenement_id']);
                        $departAt = Carbon::parse($e->debut_at->format('Y-m-d').' '.substr((string) $data['heure'], 0, 5));
                        $n = 0;
                        foreach ($records as $i) {
                            if (! $e->departs()->where('itineraire_id', $i->id)->exists()) {
                                app(CreerDepartDepuisItineraire::class)->handle($i, $e, ['depart_at' => $departAt, 'statut' => 'ferme']);
                                $n++;
                            }
                        }
                        Notification::make()->success()->title($n.' départ(s) ajouté(s) à « '.$e->titre.' »')
                            ->body('Ils sont fermés : choisissez véhicule et places, puis ouvrez-les.')
                            ->actions([Action::make('voir')->label('Ouvrir l’événement')->url(\App\Filament\Resources\Evenements\EvenementResource::getUrl('edit', ['record' => $e]))])
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageItineraires::route('/')];
    }
}
