<?php

namespace App\Filament\Resources\JournalEmails;

use App\Filament\Resources\JournalEmails\Pages\ManageJournalEmails;
use App\Models\JournalEmail;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Journal des e-mails : lecture seule. « Remis » = accepté par le service d'envoi, pas forcément lu. */
class JournalEmailResource extends Resource
{
    protected static ?string $model = JournalEmail::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $navigationLabel = 'Journal des e-mails';

    protected static ?string $modelLabel = 'e-mail';

    protected static ?string $pluralModelLabel = 'journal des e-mails';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 8;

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Envoyé le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('destinataire')->label('Destinataire')->searchable(),
                TextColumn::make('sujet')->label('Sujet')->wrap()->searchable()->placeholder('—'),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'remis' ? 'Remis au service d’envoi' : 'Échec')
                    ->color(fn (string $state) => $state === 'remis' ? 'success' : 'danger'),
                TextColumn::make('erreur')->label('Cause')->wrap()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('statut')->options(['remis' => 'Remis', 'echec' => 'Échec']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournalEmails::route('/')];
    }
}
