<?php

namespace App\Filament\Resources\ReservationsVip\Pages;

use App\Filament\Pages\PlanningVip;
use App\Filament\Resources\ReservationsVip\ReservationVipResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageReservationsVip extends ManageRecords
{
    protected static string $resource = ReservationVipResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('planning')->label('Planning')->icon('heroicon-o-calendar-days')->color('gray')->url(PlanningVip::getUrl()),
            Action::make('page')->label('Page client')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(route('vip.demande'), shouldOpenInNewTab: true),
        ];
    }
}
