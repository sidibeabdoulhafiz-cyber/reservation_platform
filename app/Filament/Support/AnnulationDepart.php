<?php

namespace App\Filament\Support;

use App\Actions\Departs\EvaluerSeuil;
use App\Models\Depart;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Bouton « Annuler le départ » : seule façon d'annuler un départ et ses réservations. */
final class AnnulationDepart
{
    public static function action(): Action
    {
        return Action::make('annulerDepart')->label('Annuler le départ')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Depart $record) => EvaluerSeuil::annulable($record) && (bool) auth()->user()?->estAdmin())
            ->requiresConfirmation()->modalHeading(fn (Depart $record) => 'Annuler le départ '.$record->nom.' ?')
            ->modalDescription(fn (Depart $record) => EvaluerSeuil::consequences($record))
            ->modalSubmitActionLabel('Oui, annuler ce départ')
            ->action(fn (Depart $record) => self::executer($record));
    }

    public static function executer(Depart $depart): void
    {
        $fait = app(EvaluerSeuil::class)->annuler($depart, auth()->user());
        Notification::make()->title($fait ? 'Départ annulé' : 'Rien à annuler')
            ->body($fait ? 'Les clients sont prévenus. Les remboursements à faire sont sur le tableau de bord.' : 'Ce départ est déjà annulé ou déjà parti.')
            ->color($fait ? 'success' : 'warning')->send();
    }
}
