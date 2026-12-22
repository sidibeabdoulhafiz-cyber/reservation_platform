<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Resources\Pages\ManageRecords;

class ManageReservations extends ManageRecords
{
    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('exporter')
                ->label('Exporter (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $req = $this->getFilteredSortedTableQuery()->with(['user', 'depart.evenement', 'typeBillet.evenement', 'reservationVip.evenement', 'voyageGroupe', 'zone'])->limit(20000)->get();

                    return \App\Support\ExportXlsx::telecharger(
                        'reservations-'.now()->format('Y-m-d').'.xlsx',
                        ['Référence', 'Client', 'Événement', 'Date choisie', 'Départ', 'Places', 'Montant (FCFA)', 'Statut', 'Créée le', 'Remboursement à faire', 'Remboursée le'],
                        $req->map(fn ($r) => [
                            $r->ref, $r->user?->name, $r->evenement()?->titre, $r->dateVoyage('d/m/Y'), $r->depart?->depart_at?->format('d/m/Y H:i'),
                            (int) $r->quantite, (int) $r->montant, $r->statut->getLabel(), $r->created_at?->format('d/m/Y H:i'),
                            $r->remboursement_a_faire ? 'oui' : 'non', $r->rembourse_at?->format('d/m/Y H:i'),
                        ]),
                        'reservations',
                        $req->count(),
                    );
                }),
        ];
    }
}
