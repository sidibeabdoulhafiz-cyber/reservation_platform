<?php

namespace App\Filament\Resources\Remerciements\Pages;

use App\Filament\Resources\Remerciements\RemerciementResource;
use App\Filament\Widgets\QuotaDesEmails;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRemerciements extends ListRecords
{
    protected static string $resource = RemerciementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RemerciementResource::pauseGenerale(),
            RemerciementResource::automatiser(),
            CreateAction::make()->label('Nouveau remerciement')->icon('heroicon-o-plus'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [QuotaDesEmails::class];
    }
}
