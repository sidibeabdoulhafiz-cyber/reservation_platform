<?php

namespace App\Filament\Resources\Paiements\Pages;

use App\Filament\Resources\Paiements\PaiementResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePaiements extends ManageRecords
{
    protected static string $resource = PaiementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('exporter')
                ->label('Exporter (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $p = $this->getFilteredSortedTableQuery()->with('reservation.user')->limit(20000)->get();

                    return \App\Support\ExportXlsx::telecharger(
                        'paiements-'.now()->format('Y-m-d').'.xlsx',
                        ['Réservation', 'Client', 'Transaction', 'Montant attendu', 'Montant déclaré', 'Statut', 'Envoyé le', 'Vérifié le'],
                        $p->map(fn ($x) => [
                            $x->reservation?->ref, $x->reservation?->user?->name, $x->transaction_id,
                            (int) $x->montant_attendu, (int) $x->montant_declare, $x->statut->getLabel(),
                            $x->created_at?->format('d/m/Y H:i'), $x->verifie_at?->format('d/m/Y H:i'),
                        ]),
                        'paiements',
                        $p->count(),
                    );
                }),
        ];
    }
}
