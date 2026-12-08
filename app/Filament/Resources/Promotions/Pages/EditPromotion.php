<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Filament\Resources\Promotions\PromotionResource;
use App\Models\Promotion;
use App\Support\Audit;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPromotion extends EditRecord
{
    protected static string $resource = PromotionResource::class;

    /** Ne garde que les cibles de la portée choisie ; un pourcentage est borné. */
    public static function nettoyer(array $data): array
    {
        $portee = $data['portee'] ?? 'itineraire';
        foreach (['itineraire' => 'itineraire_ids', 'commune' => 'communes', 'arrets' => 'zone_ids'] as $p => $champ) {
            $data[$champ] = $portee === $p ? array_values(array_filter((array) ($data[$champ] ?? []))) : null;
        }
        if (($data['type_reduction'] ?? '') === 'pourcentage') {
            $data['valeur'] = min((int) $data['valeur'], Promotion::POURCENTAGE_MAX);
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return self::nettoyer($data);
    }

    protected function afterSave(): void
    {
        Audit::noter('promotion.modifiee', 'Promotion modifiée : '.$this->record->nom, $this->record, [
            'reduction' => $this->record->libelleReduction(), 'etat' => $this->record->etat,
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn (Promotion $record) => ! $record->reservations()->exists())];
    }
}
