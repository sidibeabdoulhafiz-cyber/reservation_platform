<?php

namespace App\Filament\Resources\AvisClients\Pages;

use App\Filament\Resources\AvisClients\AvisResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAvis extends ManageRecords
{
    protected static string $resource = AvisResource::class;

    public function getSubheading(): ?string
    {
        return 'Rien n’est public tant que vous ne l’avez pas choisi. Les avis publics défilent en bas de la page d’accueil, les 24 derniers choisis.';
    }
}
