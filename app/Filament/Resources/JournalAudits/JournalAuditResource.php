<?php

namespace App\Filament\Resources\JournalAudits;

use App\Filament\Resources\JournalAudits\Pages\ManageJournalAudits;
use App\Models\JournalAudit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Journal d'audit : lecture seule (ni création, ni modification, ni suppression). */
class JournalAuditResource extends Resource
{
    protected static ?string $model = JournalAudit::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationLabel = 'Journal d’audit';

    protected static ?string $modelLabel = 'action';

    protected static ?string $pluralModelLabel = 'journal d’audit';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 9;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Quand')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('acteur_nom')->label('Qui')->searchable()->placeholder('Système'),
                TextColumn::make('action')->label('Action')->badge()->searchable(),
                TextColumn::make('resume')->label('Quoi')->wrap()->searchable(),
                TextColumn::make('motif')->label('Pourquoi')->wrap()->placeholder('—'),
                TextColumn::make('ip')->label('Adresse IP')->toggleable(isToggledHiddenByDefault: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournalAudits::route('/')];
    }
}
