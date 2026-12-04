<?php

namespace App\Filament\Resources\Diapositives\Pages;

use App\Filament\Resources\Diapositives\DiapositiveResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiapositives extends ManageRecords
{
    protected static string $resource = DiapositiveResource::class;

    public function getTitle(): string
    {
        return 'Carrousel d’accueil';
    }

    public function getSubheading(): ?string
    {
        return 'Les diapositives défilent en haut de la page d’accueil, dans l’ordre ci-dessous (glissez pour réordonner). Sans diapositive active, la bannière de présentation s’affiche seule. Réglages du défilement : Réglages → Site.';
    }

    protected function getHeaderActions(): array
    {
        return [
            DiapositiveResource::ajouterEvenements(),
            CreateAction::make()->label('Nouvelle diapositive')->modalWidth('3xl'),
        ];
    }
}
