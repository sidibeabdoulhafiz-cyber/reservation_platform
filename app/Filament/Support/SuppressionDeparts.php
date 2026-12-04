<?php

namespace App\Filament\Support;

use App\Actions\Departs\SupprimerDepart;
use App\Models\Depart;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** Boutons « Supprimer » (une ligne) et « Supprimer la sélection » des listes de départs. */
final class SuppressionDeparts
{
    public static function action(): Action
    {
        return Action::make('supprimerDepart')->label('Supprimer')->icon('heroicon-o-trash')->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (Depart $record) => 'Supprimer le départ « '.$record->nom.' » ?')
            ->modalDescription(fn (Depart $record) => app(SupprimerDepart::class)->motifRefus($record)
                ?? 'Ses arrêts sont supprimés avec lui (l’itinéraire reste dans la bibliothèque). Les paniers abandonnés (réservations expirées non payées) sont effacés. Action définitive.')
            ->modalSubmitAction(fn ($action, Depart $record) => app(SupprimerDepart::class)->motifRefus($record) ? $action->hidden() : $action)
            ->action(function (Depart $record) {
                try {
                    $n = app(SupprimerDepart::class)->handle($record);
                    Notification::make()->success()->title('Départ supprimé')->body($n ? $n.' panier(s) abandonné(s) effacé(s).' : null)->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->warning()->title('Suppression impossible')->body($e->getMessage())->persistent()->send();
                }
            });
    }

    public static function enMasse(): BulkAction
    {
        return BulkAction::make('supprimerDeparts')->label('Supprimer la sélection')->icon('heroicon-o-trash')->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Supprimer les départs sélectionnés ?')
            ->modalDescription('Les départs avec une réservation payée ou en cours, un paiement ou un billet ne sont jamais supprimés (ils seront listés : annulez-les plutôt).')
            ->action(function (Collection $records) {
                $ok = 0;
                $refus = [];
                foreach ($records as $d) {
                    try {
                        app(SupprimerDepart::class)->handle($d);
                        $ok++;
                    } catch (\RuntimeException) {
                        $refus[] = $d->nom;
                    }
                }
                Notification::make()->{$refus ? 'warning' : 'success'}()
                    ->title($ok.' départ'.($ok > 1 ? 's' : '').' supprimé'.($ok > 1 ? 's' : ''))
                    ->body($refus ? 'Gardés (réservations payées, en cours ou avec paiement) : '.Str::limit(implode(', ', $refus), 200).'. Mettez-les au statut « Annulé ».' : null)
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
