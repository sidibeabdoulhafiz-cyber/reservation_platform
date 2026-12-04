<?php

namespace App\Filament\Resources\Zones;

use App\Filament\Support\AideFrais;
use App\Filament\Resources\Zones\Pages\ManageZones;
use App\Models\Zone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Collection;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class ZoneResource extends Resource
{
    protected static ?string $model = Zone::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationLabel = 'Zones';

    protected static ?string $modelLabel = 'zone';

    protected static ?string $pluralModelLabel = 'zones';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->label('Nom')->required()->maxLength(100)->unique(ignoreRecord: true),
            AideFrais::sur(TextInput::make('prix_defaut')->label('Prix par défaut')->numeric()->minValue(0)->suffix('FCFA')
                ->helperText('Prérempli ensuite sur chaque départ.')),
            TextInput::make('ordre')->numeric()->default(0),
            Toggle::make('actif')->label('Zone active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordre')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['tarifs', 'reservations']))
            ->columns([
                TextColumn::make('nom')->searchable()->sortable()->wrap()
                    ->color(fn (Zone $record) => mb_strlen($record->nom) > 40 ? 'warning' : null),
                TextColumn::make('prix_defaut')
                    ->label('Prix défaut')->sortable()
                    ->formatStateUsing(fn ($state) => $state ? number_format((int) $state, 0, ',', ' ').' FCFA' : '—'),
                TextColumn::make('tarifs_count')->label('Utilisée dans')->alignCenter()->sortable()
                    ->formatStateUsing(fn ($state) => $state ? $state.' départ'.($state > 1 ? 's' : '') : '—'),
                TextColumn::make('reservations_count')->label('Vendue')->alignCenter()->sortable()
                    ->formatStateUsing(fn ($state) => $state ? $state.' fois' : '—')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                TextColumn::make('created_at')->label('Créée')->since()->sortable()->toggleable(),
                ToggleColumn::make('actif')->label('Active'),
            ])
            ->filters([
                Filter::make('suspectes')->label('Noms suspects (longs, avec des prix…)')
                    ->query(fn ($query) => $query->where(fn ($q) => $q->whereRaw('LENGTH(nom) > 40')
                        ->orWhere('nom', 'like', '% F %')->orWhere('nom', 'like', '%FCFA%')->orWhere('nom', 'like', '%«%')
                        ->orWhere('nom', 'like', '%(%')->orWhere('nom', 'like', '%.%'))),
                Filter::make('inutilisees')->label('Jamais utilisées (aucun départ, jamais vendues)')
                    ->query(fn ($query) => $query->whereDoesntHave('tarifs')->whereDoesntHave('reservations')),
                Filter::make('recentes')->label('Créées ces 7 derniers jours')
                    ->query(fn ($query) => $query->where('created_at', '>=', now()->subDays(7))),
                TernaryFilter::make('actif')->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('supprimer')->label('Supprimer')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Zone $record) => 'Supprimer « '.\Illuminate\Support\Str::limit($record->nom, 50).' » ?')
                    ->modalDescription(fn (Zone $record) => self::impact($record))
                    ->disabled(fn (Zone $record) => (bool) $record->reservations_count)
                    ->tooltip(fn (Zone $record) => $record->reservations_count ? 'Déjà vendue : désactivez-la plutôt.' : null)
                    ->action(fn (Zone $record) => self::supprimer(collect([$record]))),
            ])
            ->toolbarActions([
                BulkAction::make('supprimer')->label('Supprimer la sélection')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Supprimer les zones sélectionnées ?')
                    ->modalDescription('Elles sont retirées des départs et des itinéraires où elles servent d’arrêt. Les zones déjà vendues ne sont jamais supprimées (elles seront listées).')
                    ->action(fn (Collection $records) => self::supprimer($records))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('desactiver')->label('Désactiver')->icon('heroicon-o-eye-slash')->color('gray')
                    ->action(fn (Collection $records) => Zone::whereIn('id', $records->modelKeys())->update(['actif' => false]))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('activer')->label('Activer')->icon('heroicon-o-eye')->color('gray')
                    ->action(fn (Collection $records) => Zone::whereIn('id', $records->modelKeys())->update(['actif' => true]))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** Ce que la suppression va changer, dit avant de confirmer. */
    private static function impact(Zone $z): string
    {
        if ($z->reservations_count) {
            return 'Cette zone a déjà été vendue : elle ne peut pas être supprimée. Désactivez-la pour ne plus la proposer.';
        }
        $d = (int) $z->tarifs_count;
        $i = \App\Models\ItineraireArret::where('zone_id', $z->id)->distinct()->count('itineraire_id');

        return trim(($d ? 'Elle sera retirée de '.$d.' départ'.($d > 1 ? 's' : '').'. ' : '')
            .($i ? 'Elle sera retirée de '.$i.' itinéraire'.($i > 1 ? 's' : '').' de la bibliothèque. ' : '')
            .($d || $i ? '' : 'Elle n’est utilisée nulle part. ').'Cette action est définitive.');
    }

    private static function supprimer(\Illuminate\Support\Collection $zones): void
    {
        $r = app(\App\Actions\Zones\SupprimerZones::class)->handle($zones);
        $corps = collect([
            $r['departs'] ? $r['departs'].' départ(s) et '.$r['itineraires'].' itinéraire(s) mis à jour.' : null,
            $r['bloquees'] ? 'Non supprimées car déjà vendues : '.\Illuminate\Support\Str::limit(implode(', ', $r['bloquees']), 200).'. Désactivez-les plutôt.' : null,
        ])->filter()->implode(' ');
        Notification::make()->title($r['supprimees'].' zone'.($r['supprimees'] > 1 ? 's' : '').' supprimée'.($r['supprimees'] > 1 ? 's' : ''))
            ->body($corps ?: null)->{$r['bloquees'] ? 'warning' : 'success'}()->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageZones::route('/'),
        ];
    }
}
