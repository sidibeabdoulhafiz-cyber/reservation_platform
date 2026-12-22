<?php

namespace App\Filament\Resources\Remerciements\RelationManagers;

use App\Models\Campagne;
use App\Models\CampagneEnvoi;
use App\Support\EnvoiRemerciement;
use App\Support\QuotaEmails;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Les clients d'un remerciement, avec l'envoi un par un. */
class EnvoisRelationManager extends RelationManager
{
    protected static string $relationship = 'envois';

    protected static ?string $title = 'Clients';

    protected static ?string $modelLabel = 'client';

    protected static ?string $pluralModelLabel = 'clients';

    public function table(Table $table): Table
    {
        $aEnvoyer = fn (CampagneEnvoi $record) => ! $record->envoye_at && ! $this->getOwnerRecord()->arretee_at;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->orderByRaw('envoye_at IS NOT NULL')->orderBy('id'))
            ->poll('30s')
            ->emptyStateHeading('Pas encore de liste')
            ->emptyStateDescription('Pour un envoi programmé, la liste des clients est faite au moment de l’envoi.')
            ->columns([
                TextColumn::make('user.name')->label('Client')->searchable(),
                TextColumn::make('user.email')->label('E-mail')->searchable(),
                TextColumn::make('push_at')->label('Notification')->visible(fn () => $this->getOwnerRecord()->canal !== 'email')->placeholder('En attente')
                    ->formatStateUsing(fn (CampagneEnvoi $record) => $record->push_ok ? 'Envoyée' : 'Pas activée')->color(fn (CampagneEnvoi $record) => $record->push_ok ? 'success' : 'gray'),
                TextColumn::make('etat')->label('État')->badge()
                    ->state(fn (CampagneEnvoi $record) => $record->envoye_at ? 'Parti le '.$record->envoye_at->format('d/m à H:i') : ($record->tentatives >= Campagne::MAX_TENTATIVES ? 'Échec' : 'En attente'))
                    ->color(fn (CampagneEnvoi $record) => $record->envoye_at ? 'success' : ($record->tentatives >= Campagne::MAX_TENTATIVES ? 'warning' : 'gray')),
            ])
            ->filters([
                TernaryFilter::make('envoye_at')->label('Envoi')->nullable()->trueLabel('Partis')->falseLabel('Pas encore partis'),
            ])
            ->recordActions([
                Action::make('envoyer')->label('Envoyer')->icon('heroicon-o-paper-airplane')->visible($aEnvoyer)
                    ->action(function (CampagneEnvoi $record) {
                        if (in_array($this->getOwnerRecord()->canal, ['email', 'deux'], true) && QuotaEmails::etat()['restants'] === 0) {
                            Notification::make()->warning()->title('Plus d’e-mail disponible aujourd’hui')->body('Réessayez demain.')->send();

                            return;
                        }
                        EnvoiRemerciement::envoyer($record)
                            ? Notification::make()->success()->title('Remerciement parti')->send()
                            : Notification::make()->warning()->title('Rien n’est parti')->body('Déjà envoyé, client désinscrit, notifications pas activées, ou service d’envoi en panne : voir le Suivi des e-mails.')->send();
                    }),
                Action::make('retirer')->label('Retirer')->icon('heroicon-o-x-mark')->color('gray')->visible($aEnvoyer)
                    ->requiresConfirmation()->modalDescription('Ce client ne recevra pas ce remerciement.')
                    ->action(fn (CampagneEnvoi $record) => $record->delete()),
            ]);
    }
}
