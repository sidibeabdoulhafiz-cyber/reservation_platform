<?php

namespace App\Filament\Support;

use App\Support\FraisPaiement;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Html;

/**
 * Ajoute sous un champ de prix l'aide aux frais Mobile Money, mise à jour pendant la saisie :
 * net estimé, alerte petit montant, prix ronds proposés avec un bouton « Utiliser ce prix ».
 */
final class AideFrais
{
    public static function sur(TextInput $champ, bool $compact = false): TextInput
    {
        $nom = $champ->getName();

        return $champ->live(debounce: 500)->belowContent(function (TextInput $component) use ($nom, $compact) {
            $prix = (int) $component->getState();
            if ($prix <= 0) {
                return null;
            }
            if ($compact) {
                // Dans un tableau d'arrêts : une seule ligne discrète (le détail est sur la page Zones).
                return [Html::make('<span style="font-size:.72rem;opacity:.7;white-space:nowrap">net ≈ '.e(FraisPaiement::f(FraisPaiement::net($prix))).'</span>')];
            }
            $suggestions = FraisPaiement::suggestions($prix);

            return [
                Html::make(view('filament.aide-frais', ['prix' => $prix, 'suggestions' => $suggestions])->render()),
                Actions::make(collect($suggestions)->values()->map(fn (array $s, int $i) => Action::make('utiliser_'.$nom.'_'.$i)
                    ->label('Utiliser '.FraisPaiement::f($s['prix']))
                    ->link()->size('sm')
                    // Recalculé au clic à partir du prix saisi à ce moment-là (jamais une valeur envoyée par le navigateur).
                    // $component est le champ lui-même (y compris sa copie dans une ligne d'arrêt du départ).
                    ->action(function () use ($component, $i) {
                        $choix = FraisPaiement::suggestions((int) $component->getState())[$i]['prix'] ?? null;
                        if ($choix) {
                            $component->state($choix);
                        }
                    }))->all()),
            ];
        });
    }
}
