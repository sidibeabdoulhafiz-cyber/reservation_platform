<?php

namespace App\Filament\Resources\Absences\Pages;

use App\Filament\Resources\Absences\AbsenceResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAbsences extends ManageRecords
{
    protected static string $resource = AbsenceResource::class;

    protected static ?string $title = 'Payés, QR code jamais scanné';

    public function getSubheading(): ?string
    {
        return 'Ils ont payé, mais leur QR code n’a été scanné ni à l’aller ni au retour. Voici ce qu’ils ont répondu. Rien n’est remboursé sans vous.';
    }
}
