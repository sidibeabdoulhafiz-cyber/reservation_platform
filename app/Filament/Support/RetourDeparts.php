<?php

namespace App\Filament\Support;

use App\Models\Depart;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** « Heure de retour » : 30 min ou 1 h après la fin, ou une heure précise, pour plusieurs départs en une fois. */
final class RetourDeparts
{
    /** @param  \Closure(): \App\Models\Evenement  $evenement */
    public static function action(\Closure $evenement): Action
    {
        $departs = fn () => $evenement()->departs()->where('statut', '!=', 'annule');

        return Action::make('reglerRetour')->label('Heure de retour')->icon('heroicon-o-clock')->color('primary')
            ->visible(fn () => $departs()->exists())
            ->modalHeading('Heure de retour de tous les cars de cet événement')
            ->modalDescription('Le choix remplace le retour de tous les départs de l’événement. Pour un seul car : bouton « Modifier » de ce départ, champ « Retour ».')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema(self::champs())
            ->fillForm(fn () => ['choix' => ($d = $departs()->first()) ? (int) ($d->retour_apres_min ?? ($d->retour_at ? 0 : 30)) : 30, 'heure' => $d?->retour_at?->format('H:i')])
            ->action(fn (array $data) => self::appliquer($departs()->with(['evenement', 'tarifs.zone'])->get(), $data));
    }

    public static function enMasse(): BulkAction
    {
        return BulkAction::make('reglerRetours')->label('Heure de retour')->icon('heroicon-o-clock')
            ->modalHeading('Heure de retour des départs sélectionnés')->modalSubmitActionLabel('Enregistrer')
            ->schema(self::champs())
            ->action(fn (Collection $records, array $data) => self::appliquer($records->load(['evenement', 'tarifs.zone']), $data))
            ->deselectRecordsAfterCompletion();
    }

    private static function champs(): array
    {
        return [
            Radio::make('choix')->label('Le car repart')->options(Depart::RETOURS)->default(30)->required()->live(),
            TimePicker::make('heure')->label('Heure précise')->seconds(false)->required()
                ->visible(fn (Get $get) => $get('choix') !== null && (int) $get('choix') === 0)
                ->helperText('Une heure après minuit est comptée le lendemain.'),
            Toggle::make('prevenir')->label('Prévenir par e-mail les clients qui ont déjà leur billet')->default(false),
        ];
    }

    private static function appliquer(Collection $departs, array $data): void
    {
        $minutes = (int) $data['choix'];
        $n = 0;
        foreach ($departs as $d) {
            $retour = null;
            if (! $minutes) {
                // Événement sur plusieurs jours : l'heure est posée sur le jour du départ, pas sur le dernier jour.
                $retour = Carbon::parse($d->depart_at->format('Y-m-d').' '.substr((string) $data['heure'], 0, 5));
                if ($retour->lte($d->depart_at)) {
                    $retour->addDay();
                }
            }
            $d->fill(['retour_apres_min' => $minutes ?: null, 'retour_at' => $retour])->save();
            if (! $d->wasChanged(['retour_apres_min', 'retour_at'])) {
                continue;
            }
            $n++;
            if (! empty($data['prevenir']) && $d->depart_at->isFuture()) {
                $d->prevenirPassagers('Heure de retour', 'le car repart : '.$d->retourTexte('l j F à H\hi').'. Il n’attend pas les retardataires.');
            }
        }
        Audit::noter('depart.retour_regle', 'Heure de retour réglée sur '.$n.' départ(s)', null, ['minutes' => $minutes, 'departs' => $departs->pluck('id')->all()]);
        Notification::make()->success()->title($n.' départ'.($n > 1 ? 's' : '').' mis à jour')->body('Retour : '.($departs->first()?->retourTexte('H\hi') ?? '—').'.')->send();
    }
}
