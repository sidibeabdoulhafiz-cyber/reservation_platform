<?php

namespace App\Filament\Resources\Evenements\Pages;

use App\Filament\Resources\Evenements\EvenementResource;
use App\Models\Evenement;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEvenement extends EditRecord
{
    use \Livewire\WithFileUploads;

    /** Affiche choisie dans « Importer » (lue dans le navigateur, envoyée seulement pour devenir l'image de l'événement). */
    public $affiche = null;

    protected static string $resource = EvenementResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->titre;
    }

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Support\ImportDocument::action($this->getRecord()),
            Action::make('voir')->label('Voir la page publique')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn (Evenement $record) => $record->urlPublique(), shouldOpenInNewTab: true)
                ->visible(fn (Evenement $record) => $record->statut === 'publie'),
            \Filament\Actions\ActionGroup::make(EvenementResource::actionsLienPrive())->label('Lien privé')->icon('heroicon-o-lock-closed')->button()->color('gray')
                ->visible(fn () => $this->getRecord()->estPrive()),
            \App\Filament\Support\RetourDeparts::action(fn () => $this->getRecord())->after(fn () => $this->dispatch('retours-regles')),
            \App\Filament\Resources\Remerciements\RemerciementResource::lien(),
            Action::make('participants')->label('Participants par commune')->icon('heroicon-o-printer')->color('gray')
                ->url(fn (Evenement $record) => route('evenements.participants', $record->id), shouldOpenInNewTab: true),
            Action::make('reservations')->label('Réservations')->icon('heroicon-o-ticket')->color('gray')
                ->url(fn (Evenement $record) => \App\Filament\Resources\Reservations\ReservationResource::getUrl('index', ['filters' => ['evenement' => ['value' => $record->id]]])),
            Action::make('publier')->label('Publier')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Evenement $record) => $record->statut === 'brouillon')
                ->requiresConfirmation()
                ->modalDescription('L’événement sera visible sur le site ; les réservations s’ouvrent pour ses départs « ouverts ».')
                ->action(function (Evenement $record) {
                    $record->update(['statut' => 'publie']);
                    $this->refreshFormData(['statut']);
                }),
            DeleteAction::make()
                ->visible(fn (Evenement $record) => ! $record->departs()->whereHas('reservations')->exists()),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Événement enregistré';
    }
}
