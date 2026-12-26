<?php

namespace App\Filament\Resources\Reclamations\Pages;

use App\Filament\Resources\Reclamations\ReclamationResource;
use Filament\Resources\Pages\ManageRecords;

class ManageReclamations extends ManageRecords
{
    protected static string $resource = ReclamationResource::class;

    protected static ?string $title = 'Le client réclame toujours son remboursement';

    public function getSubheading(): ?string
    {
        return 'Vous avez coché « Remboursé », mais ces clients disent ne pas avoir reçu l’argent. Ils ne sont pas comptés dans « À rembourser ».';
    }
}
