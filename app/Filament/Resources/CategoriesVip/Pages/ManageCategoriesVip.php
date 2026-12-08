<?php

namespace App\Filament\Resources\CategoriesVip\Pages;

use App\Filament\Resources\CategoriesVip\CategorieVipResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCategoriesVip extends ManageRecords
{
    protected static string $resource = CategorieVipResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter une catégorie')];
    }
}
