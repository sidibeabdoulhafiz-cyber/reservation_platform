<?php

namespace App\Filament\Resources\ChangementsArret\Pages;

use App\Filament\Resources\ChangementsArret\ChangementArretResource;
use Filament\Resources\Pages\ManageRecords;

class ManageChangementsArret extends ManageRecords
{
    protected static string $resource = ChangementArretResource::class;

    public function getSubheading(): ?string
    {
        return 'Des clients demandent à monter ailleurs. Rien ne change tant que vous n’avez pas validé.';
    }
}
