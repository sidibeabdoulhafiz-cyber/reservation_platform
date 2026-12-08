<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Filament\Resources\Promotions\PromotionResource;
use App\Support\Audit;
use Filament\Resources\Pages\CreateRecord;

class CreatePromotion extends CreateRecord
{
    protected static string $resource = PromotionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return EditPromotion::nettoyer($data) + ['cree_par' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        Audit::noter('promotion.creee', 'Promotion créée : '.$this->record->nom, $this->record, [
            'reduction' => $this->record->libelleReduction(), 'etat' => $this->record->etat,
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
