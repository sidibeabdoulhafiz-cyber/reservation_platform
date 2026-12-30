<?php

namespace App\Filament\Resources\Remerciements\Pages;

use App\Mail\RemerciementEvenement;
use App\Models\Campagne;
use App\Support\Alertes;
use App\Support\EnvoiRemerciement;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Mail;

/** Bouton « M'envoyer un essai » : l'administrateur reçoit l'e-mail ou la notification tels que les clients le verront. */
trait EnvoieUnEssai
{
    protected function essai(): Action
    {
        return Action::make('essai')->label('M’envoyer un exemple')->icon('heroicon-o-paper-airplane')->color('gray')
            ->action(function () {
                $d = $this->form->getState();
                try {
                    $moi = auth()->user();
                    $c = new Campagne([
                        'evenement_id' => $d['evenement_id'] ?? $this->getRecord()?->evenement_id,
                        'sujet' => $d['sujet'] ?? '', 'message' => $d['message'] ?? '', 'push_texte' => $d['push_texte'] ?? null,
                        'services' => array_values((array) ($d['services'] ?? [])), 'evenements_a_venir' => (bool) ($d['evenements_a_venir'] ?? false),
                    ]);
                    $canal = $d['canal'] ?? $this->getRecord()?->canal ?? 'deux';
                    if ($canal !== 'email') {
                        Alertes::pousser([EnvoiRemerciement::notification($c, $moi)])
                            ? Notification::make()->success()->title('Notification envoyée sur votre appareil')->send()
                            : Notification::make()->warning()->title('Aucun de vos appareils n’a reçu la notification')->body('Ouvrez la page « Alertes » du site sur votre téléphone avec ce compte et touchez « Activer ».')->send();
                    }
                    if ($canal !== 'push') {
                        Mail::to($moi->email)->send(new RemerciementEvenement($c, $moi));
                        Notification::make()->success()->title('Essai envoyé à '.$moi->email)->send();
                    }
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title('L’essai n’est pas parti')->body('La cause est dans le Suivi des e-mails.')->send();
                }
            });
    }
}
