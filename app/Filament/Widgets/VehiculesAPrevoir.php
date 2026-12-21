<?php

namespace App\Filament\Widgets;

use App\Actions\Departs\GererRenfort;
use App\Models\Depart;
use App\Models\Vehicule;
use App\Support\Renfort;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Illuminate\Validation\ValidationException;

/** Alerte forte en haut du tableau de bord : des clients attendent un véhicule, ou un véhicule est complet. */
class VehiculesAPrevoir extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    protected string $view = 'filament.widgets.vehicules-a-prevoir';

    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return ['lignes' => Renfort::aPrevoir()];
    }

    public function ajouterAction(): Action
    {
        return Action::make('ajouter')->label('Ajouter un véhicule')->icon('heroicon-o-plus')
            ->modalHeading(fn (array $arguments) => 'Ajouter un véhicule pour '.$this->depart($arguments)?->nom)
            ->modalDescription('Un nouveau départ est créé à la même heure, avec les mêmes arrêts et les mêmes prix. Les clients en attente y sont placés, ceux qui ont payé d’abord, et ils sont prévenus. Ce véhicule est maintenu d’office : la règle des '.config('cotatrans.seuil_maintien_pourcent', 50).' % ne l’annulera pas.')
            ->schema(fn (array $arguments) => [
                Select::make('vehicule_id')->label('Véhicule')->required()->searchable()
                    ->options($this->vehicules($this->depart($arguments)))
                    ->helperText('Les véhicules déjà pris ce jour-là ne sont pas proposés. Nouveau véhicule : créez-le d’abord dans « Véhicules ».'),
            ])
            ->modalSubmitActionLabel('Ajouter ce véhicule')
            ->action(function (array $arguments, array $data) {
                abort_unless(auth()->user()?->estAdmin(), 403);
                $d = $this->depart($arguments);
                $v = Vehicule::where('actif', true)->findOrFail($data['vehicule_id']);
                try {
                    $nouveau = app(GererRenfort::class)->ajouterVehicule($d, $v, $v->conducteur_id);
                } catch (ValidationException $e) {
                    Notification::make()->title('Véhicule non ajouté')->body(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }
                $reste = (int) Renfort::enAttente()->where('depart_id', $d->id)->sum('quantite');
                Notification::make()->title('Véhicule ajouté : '.$v->nom)
                    ->body($nouveau->places_reservees.' place(s) occupée(s) sur '.$nouveau->places_total.'.'.($reste ? ' '.$reste.' personne(s) attendent encore : ajoutez un autre véhicule.' : ''))
                    ->color($reste ? 'warning' : 'success')->send();
            });
    }

    public function rembourserAction(): Action
    {
        return Action::make('rembourser')->label('Pas de véhicule : annuler et rembourser')->color('gray')->icon('heroicon-o-banknotes')
            ->requiresConfirmation()->modalHeading('Annuler les réservations en attente ?')
            ->modalDescription(function (array $arguments) {
                $r = Renfort::enAttente()->where('depart_id', $arguments['depart'] ?? 0)->get();
                $p = $r->where('statut', \App\Enums\ReservationStatus::Payee);

                return $r->sum('quantite').' personne(s) seront prévenues par e-mail. À rembourser : '.number_format((int) $p->sum('montant'), 0, ',', ' ').' FCFA pour '.$p->sum('quantite').' personne(s). Les passagers déjà placés dans le premier véhicule ne sont pas touchés. Cette action ne peut pas être défaite.';
            })
            ->modalSubmitActionLabel('Annuler et rembourser')
            ->action(function (array $arguments) {
                abort_unless(auth()->user()?->estAdmin(), 403);
                $n = app(GererRenfort::class)->rembourser($this->depart($arguments));
                Notification::make()->title($n.' réservation(s) annulée(s)')->body('Les montants payés sont dans « Remboursements ».')->success()->send();
                $this->dispatch('remboursements-changes');
            });
    }

    private function depart(array $arguments): ?Depart
    {
        return Depart::with('evenement')->find($arguments['depart'] ?? null);
    }

    /** @return array<int, string> */
    private function vehicules(?Depart $d): array
    {
        if (! $d) {
            return [];
        }
        $pris = Depart::whereDate('depart_at', $d->depart_at->toDateString())->whereNotIn('statut', ['annule', 'termine'])->whereNotNull('vehicule_id')->pluck('vehicule_id');

        return Vehicule::where('actif', true)->whereNotIn('id', $pris)->orderByDesc('capacite')->get()
            ->mapWithKeys(fn (Vehicule $v) => [$v->id => $v->nom.' · '.$v->capacite.' places'])->all();
    }
}
