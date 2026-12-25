<?php

namespace App\Filament\Widgets;

use App\Actions\Departs\EvaluerSeuil;
use App\Actions\Departs\FusionnerDeparts;
use App\Actions\Reservations\MarquerRembourse;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Support\AnnulationDepart;
use App\Filament\Support\FusionDeparts;
use App\Models\Depart;
use App\Models\Reservation;
use App\Support\ListeRemboursements;
use App\Support\PaiementJourJ;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

/** Départs peu remplis à décider (maintenir ou annuler, jamais automatique) et remboursements à faire. */
class Remboursements extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    protected string $view = 'filament.widgets.remboursements';

    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** Au-delà, un départ peu rempli est normal : les ventes viennent de commencer. */
    private const JOURS = 7;

    #[On('remboursements-changes')]
    public function actualiser(): void {}

    public function rembourseAction(): Action
    {
        return Action::make('rembourse')->label('Remboursé')->icon('heroicon-o-check')->color('success')->size('sm')
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Client remboursé ? '.Reservation::with('user')->find($arguments['r'] ?? 0)?->user?->name)
            ->modalDescription('À confirmer seulement après avoir réellement envoyé l’argent. Le client sort alors de la liste.')
            ->action(function (array $arguments) {
                $fait = app(MarquerRembourse::class)->handle(Reservation::findOrFail($arguments['r'] ?? 0), auth()->user());
                Notification::make()->title($fait ? 'Remboursement noté' : 'Déjà noté comme remboursé')->color($fait ? 'success' : 'warning')->send();
            });
    }

    public function maintenirAction(): Action
    {
        return Action::make('maintenir')->label('Maintenir')->icon('heroicon-o-check')->color('success')->size('sm')
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Maintenir le départ '.Depart::find($arguments['d'] ?? 0)?->nom.' ?')
            ->modalDescription('Le car part même s’il n’est pas assez rempli. Le départ ne sera plus signalé.')
            ->action(function (array $arguments) {
                $fait = app(EvaluerSeuil::class)->maintenir(Depart::findOrFail($arguments['d'] ?? 0), auth()->user());
                Notification::make()->title($fait ? 'Départ maintenu' : 'Déjà décidé')->color($fait ? 'success' : 'warning')->send();
            });
    }

    public function annulerDepartAction(): Action
    {
        return Action::make('annulerDepart')->label('Annuler ce départ')->icon('heroicon-o-x-circle')->color('danger')->outlined()->size('sm')
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Annuler le départ '.Depart::find($arguments['d'] ?? 0)?->nom.' ?')
            ->modalDescription(fn (array $arguments) => ($d = Depart::find($arguments['d'] ?? 0)) ? EvaluerSeuil::consequences($d) : '')
            ->modalSubmitActionLabel('Oui, annuler ce départ')
            ->action(fn (array $arguments) => AnnulationDepart::executer(Depart::findOrFail($arguments['d'] ?? 0)));
    }

    public function fusionnerAction(): Action
    {
        return FusionDeparts::proposition()->size('sm');
    }

    protected function getViewData(): array
    {
        $imminents = self::imminents();
        $aFaire = ListeRemboursements::aFaire();

        return [
            'seuil' => (int) config('cotatrans.seuil_maintien_pourcent', 50),
            'jours' => self::JOURS,
            'imminents' => $imminents,
            'fusions' => app(FusionnerDeparts::class)->propositions($imminents->pluck('depart')),
            'personnes' => (int) $aFaire->sum('places'),
            'montant' => (int) $aFaire->sum('montant'),
            'groupes' => $aFaire->groupBy('groupe'),
            'lien' => ReservationResource::getUrl('index', ['filters' => ['remboursement_a_faire' => ['value' => '1']]]),
        ];
    }

    /** Départs des prochains jours, avec des clients, encore sous le seuil de places (même calcul qu'EvaluerSeuil) : à l'administrateur de décider. */
    public static function imminents(): Collection
    {
        $seuil = (int) config('cotatrans.seuil_maintien_pourcent', 50);
        $departs = Depart::with(['evenement', 'vehicule', 'tarifs.zone'])->where('statut', 'ouvert')->whereNull('seuil_evalue_at')
            ->whereBetween('depart_at', [now(), now()->addDays(self::JOURS)])->orderBy('depart_at')->get();
        $parDepart = Reservation::whereIn('depart_id', $departs->pluck('id'))->attendues()->get()->groupBy('depart_id');

        return $departs->map(function (Depart $d) use ($parDepart, $seuil) {
            $r = $parDepart->get($d->id, collect());
            $payees = $r->where('statut', ReservationStatus::Payee);
            $comptees = (int) (PaiementJourJ::compteDansSeuil() ? $r : $payees)->sum('quantite');
            $requis = (int) ceil($d->places_total * $seuil / 100);

            return [
                'depart' => $d,
                'comptees' => $comptees,
                'requis' => $requis,
                'manque' => max(0, $requis - $comptees),
                'inscrits' => (int) $r->sum('quantite'),
                'personnes' => (int) $payees->sum('quantite'),
                'montant' => (int) $payees->sum('montant'),
                'clients' => $payees->isEmpty() ? collect() : ListeRemboursements::siAnnule($d->id),
                'decision' => $d->depart_at->copy()->subHours((int) config('cotatrans.seuil_evaluation_heures', 24)),
            ];
        })->filter(fn (array $l) => $l['inscrits'] > 0 && $l['manque'] > 0)->values();
    }
}
