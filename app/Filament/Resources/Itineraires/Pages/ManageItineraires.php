<?php

namespace App\Filament\Resources\Itineraires\Pages;

use App\Filament\Resources\Itineraires\ItineraireResource;
use App\Filament\Support\ImportDocument;
use Filament\Resources\Pages\ManageRecords;

class ManageItineraires extends ManageRecords
{
    protected static string $resource = ItineraireResource::class;

    public function getSubheading(): ?string
    {
        return 'Chaque départ enregistré ajoute son trajet ici (arrêts, prix, points de rendez-vous, écarts d’horaire). Un trajet modifié devient une nouvelle variante. Pour un nouvel événement : onglet Départs → « Depuis la bibliothèque ».';
    }

    protected function getHeaderActions(): array
    {
        return [ImportDocument::bibliotheque()];
    }
}
