<?php

namespace App\Filament\Resources\Evenements\Pages;

use App\Filament\Resources\Evenements\EvenementResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEvenements extends ListRecords
{
    use \Livewire\WithFileUploads;

    /** Affiche choisie dans « Importer » (lue dans le navigateur, envoyée seulement pour devenir l'image de l'événement). */
    public $affiche = null;

    protected static string $resource = EvenementResource::class;

    protected function getHeaderActions(): array
    {
        return [\App\Filament\Support\ImportDocument::action(), CreateAction::make()->label('Ajouter un événement')];
    }
}
