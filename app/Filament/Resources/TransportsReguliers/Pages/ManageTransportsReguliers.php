<?php

namespace App\Filament\Resources\TransportsReguliers\Pages;

use App\Filament\Resources\TransportsReguliers\TransportRegulierResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageTransportsReguliers extends ManageRecords
{
    protected static string $resource = TransportRegulierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scolaire')->label('Page transport scolaire')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(route('regulier.scolaire'), shouldOpenInNewTab: true),
            Action::make('personnel')->label('Page transport du personnel')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(route('regulier.personnel'), shouldOpenInNewTab: true),
        ];
    }
}
