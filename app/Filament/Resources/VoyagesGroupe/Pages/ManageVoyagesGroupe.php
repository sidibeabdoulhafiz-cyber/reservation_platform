<?php

namespace App\Filament\Resources\VoyagesGroupe\Pages;

use App\Filament\Resources\VoyagesGroupe\VoyageGroupeResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageVoyagesGroupe extends ManageRecords
{
    protected static string $resource = VoyageGroupeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')->label('Page client')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(route('groupe.demande'), shouldOpenInNewTab: true),
        ];
    }
}
