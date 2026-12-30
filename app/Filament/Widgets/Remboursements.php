<?php

namespace App\Filament\Widgets;

use App\Actions\Departs\EvaluerSeuil;
use App\Actions\Departs\FusionnerDeparts;
use App\Actions\Reservations\LeverAnnulation;
use App\Actions\Reservations\ContinuerVoyage;
use App\Actions\Reservations\MarquerRembourse;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Support\AnnulationDepart;
use App\Filament\Support\FusionDeparts;
use App\Models\Depart;
use App\Models\Reservation;
use App\Support\ListeRemboursements;
use App\Support\PaiementJourJ;
use App\Support\QuestionRemboursement;
use App\Support\SuiviReprises;
use App\Support\ExempleEmail;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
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

    /** Vrai sur la page « Remboursements » : le détail reste hors du tableau de bord. */
    public bool $surPage = false;

    #[On('remboursements-changes')]
    public function actualiser(): void {}

    /** Compteurs du tableau de bord et du menu : à jour tout de suite. */
    private function rafraichir(): void
    {
        $this->dispatch('remboursements-changes');
        $this->dispatch('refresh-sidebar');
    }

    public function rembourseAction(): Action
    {
        return Action::make('rembourse')->label('Remboursé')->icon('heroicon-o-check')->color('success')->size('sm')
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Client remboursé ? '.Reservation::with('user')->find($arguments['r'] ?? 0)?->user?->name)
            ->modalDescription(fn (array $arguments) => (Reservation::with('paiements')->find($arguments['r'] ?? 0)?->consigneRemboursement() ?? '').'. À confirmer seulement après avoir réellement envoyé l’argent. Le client sort de la liste, puis le site lui demande de confirmer qu’il l’a reçu.')
            ->action(function (array $arguments) {
                $fait = app(MarquerRembourse::class)->handle(Reservation::findOrFail($arguments['r'] ?? 0), auth()->user());
                $this->rafraichir();
                Notification::make()->title($fait ? 'Remboursement noté' : 'Déjà noté comme remboursé')->color($fait ? 'success' : 'warning')->send();
            });
    }

    public function remettreAction(): Action
    {
        return Action::make('remettre')->label('Pas encore remboursé')->color('gray')->size('sm')
            ->requiresConfirmation()->modalHeading('Remettre ce client à rembourser ?')
            ->modalDescription('Si le client a répondu « Oui » par erreur. Il revient dans la liste « À rembourser maintenant ».')
            ->action(function (array $arguments) {
                $fait = app(MarquerRembourse::class)->remettre(Reservation::findOrFail($arguments['r'] ?? 0), auth()->user());
                $this->rafraichir();
                Notification::make()->title($fait ? 'Client remis dans la liste' : 'Déjà changé')->color($fait ? 'success' : 'warning')->send();
            });
    }

    /** Noté « Remboursé », mais le client dit avoir voyagé : retirer le remboursement s'il n'a jamais été envoyé. */
    public function corrigerAction(): Action
    {
        return Action::make('corriger')->label('Aucun argent envoyé')->color('info')->size('sm')
            ->requiresConfirmation()->modalHeading('Retirer ce remboursement ?')
            ->modalDescription('À faire seulement si vous n’avez pas envoyé d’argent à ce client. Le remboursement est retiré de vos comptes et le voyage est maintenu. Si vous avez vraiment envoyé l’argent, ne changez rien et contactez le client.')
            ->modalSubmitActionLabel('Oui, aucun argent envoyé')->modalCancelActionLabel('Fermer')
            ->action(function (array $arguments) {
                $fait = app(ContinuerVoyage::class)->corriger(Reservation::findOrFail($arguments['r'] ?? 0), auth()->user());
                $this->rafraichir();
                Notification::make()->title($fait ? 'Remboursement retiré' : 'Déjà changé')->color($fait ? 'success' : 'warning')->send();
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

    /** « Annuler les annulations » : e-mail à chaque client, billets réactivés dès sa confirmation. */
    public function leverAction(): Action
    {
        return Action::make('lever')->label('Annuler les annulations')->icon('heroicon-o-arrow-path')->size('sm')
            ->modalHeading('Annuler les annulations ?')
            ->modalDescription('Les départs rouvrent sur le site et les places de ces clients sont gardées. Chacun reçoit un e-mail pour confirmer. Vérifiez d’abord que vous avez un véhicule et un chauffeur. Décochez un client déjà remboursé, même en partie.')
            ->modalSubmitActionLabel('Oui, prévenir les clients')->modalCancelActionLabel('Fermer')
            ->schema(function () {
                $enMasse = LeverAnnulation::possibles(false)->pluck('id');

                return [CheckboxList::make('clients')->label('Clients')->bulkToggleable()->required()
                ->options($this->reprenables()->mapWithKeys(fn (Reservation $r) => [$r->id => ($r->user?->name ?? 'Client').' · '.$r->quantite.' place'.($r->quantite > 1 ? 's' : '').' · '.$r->depart->nom.', '.$r->depart->depart_at->format('d/m à H\hi')
                    .($r->enReprise() ? ' (déjà prévenu : lui renvoyer l’e-mail)' : ($r->reprise_reponse === 'non' ? ' (préfère être remboursé)' : (! $enMasse->contains($r->id) ? ' (annulé à part)' : '')))])->all())
                ->default($this->reprenables()->filter(fn (Reservation $r) => ! $r->reprise_proposee_at && $enMasse->contains($r->id))->modelKeys())];
            })
            ->extraModalFooterActions(ExempleEmail::bouton())
            ->action(fn (array $data, Action $action, array $arguments) => ExempleEmail::ou($action, $arguments, fn () => $this->exempleReprise($data['clients'] ?? []), fn () => $this->prevenir($data['clients'] ?? [])));
    }

    /** La même chose pour une seule personne ; les autres clients du départ ne changent pas. */
    public function leverUnAction(): Action
    {
        return Action::make('leverUn')->icon('heroicon-o-arrow-path')->size('sm')
            ->label(fn (array $arguments) => ($arguments['prevenu'] ?? false) ? 'Renvoyer l’e-mail' : 'Annuler son annulation')
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Annuler l’annulation de '.Reservation::with('user')->find($arguments['r'] ?? 0)?->user?->name.' ?')
            ->modalDescription('Seul ce client reçoit l’e-mail. Sa place est gardée et ses QR codes redeviennent valables dès qu’il confirme. Si son départ était annulé, il rouvre sur le site. Les autres clients restent annulés.')
            ->modalSubmitActionLabel('Oui, prévenir ce client')->modalCancelActionLabel('Fermer')
            ->extraModalFooterActions(ExempleEmail::bouton())
            ->action(fn (array $arguments, Action $action) => ExempleEmail::ou($action, $arguments, fn () => $this->exempleReprise([$arguments['r'] ?? 0]), fn () => $this->prevenir([$arguments['r'] ?? 0])));
    }

    private function exempleReprise(array $ids): \App\Mail\RepriseVoyage
    {
        $r = Reservation::with(['user', 'depart.tarifs.zone'])->whereKey($ids)->firstOrFail();

        return new \App\Mail\RepriseVoyage($r, app(\App\Actions\Departs\FusionnerDeparts::class)->rendezVous($r->depart, (int) $r->zone_id));
    }

    private function prevenir(array $ids): void
    {
        try {
            $n = app(LeverAnnulation::class)->proposer($ids, auth()->user())->count();
            Notification::make()->success()->title($n > 1 ? 'Clients prévenus : '.$n : 'Client prévenu')->body('Les QR codes seront valables dès la confirmation.')->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Rien n’a été changé')->body(collect($e->errors())->flatten()->first())->persistent()->send();
        }
    }

    public function reactiverAction(): Action
    {
        return Action::make('reactiver')->label('Voyage maintenu, rien à rembourser')->icon('heroicon-o-check-badge')->color('info')->size('sm')
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Voyage maintenu pour '.Reservation::with('user')->find($arguments['r'] ?? 0)?->user?->name.' ?')
            ->modalDescription(fn (array $arguments) => ($r = Reservation::with('depart')->find($arguments['r'] ?? 0)) && LeverAnnulation::voyageFait($r)
                ? 'Son départ est passé. À confirmer seulement si ce client a bien voyagé avec CotaTrans. Il sort des remboursements et ne reçoit aucun message.'
                : 'À confirmer seulement si ce client vous a dit qu’il vient. Ses QR codes sont valables tout de suite, il les reçoit par e-mail, et il sort des remboursements.')
            ->modalSubmitActionLabel('Oui, rien à rembourser')->modalCancelActionLabel('Fermer')
            ->action(function (array $arguments) {
                $etat = app(LeverAnnulation::class)->confirmer(Reservation::findOrFail($arguments['r'] ?? 0), auth()->user());
                $this->rafraichir();
                Notification::make()->title(match ($etat) {
                    'ok' => 'Voyage maintenu, rien à rembourser', 'deja' => 'Déjà fait', 'rembourse' => 'Ce client a déjà été remboursé',
                    'passe' => 'Ce départ est passé', default => 'Impossible : plus assez de places ou billets incomplets',
                })->color(in_array($etat, ['ok', 'deja'], true) ? 'success' : 'danger')->send();
            });
    }

    /** Le client a confirmé son voyage : sa ligne quitte la page. */
    public function classerAction(): Action
    {
        return Action::make('classer')->label('Voyage maintenu, rien à rembourser')->icon('heroicon-o-check-badge')->color('success')->size('sm')
            ->action(fn (array $arguments) => $this->classer((int) ($arguments['r'] ?? 0)));
    }

    public function classerTousAction(): Action
    {
        return Action::make('classerTous')->label('Tous les confirmés : voyage maintenu')->icon('heroicon-o-check-badge')->color('success')->size('sm')
            ->requiresConfirmation()->modalHeading('Retirer tous les clients confirmés de cette page ?')
            ->modalDescription('Leur voyage a lieu et il n’y a rien à leur rembourser. Leurs réservations et leurs QR codes restent valables.')
            ->modalSubmitActionLabel('Oui, voyage maintenu')->modalCancelActionLabel('Fermer')
            ->action(fn () => $this->classer(null));
    }

    private function classer(?int $id): void
    {
        $n = app(LeverAnnulation::class)->classer(auth()->user(), $id);
        $this->rafraichir();
        Notification::make()->title($n ? 'Voyage maintenu, rien à rembourser' : 'Déjà fait')->color($n ? 'success' : 'warning')->send();
    }

    private function reprenables(): Collection
    {
        return LeverAnnulation::possibles()->with(['user', 'depart'])->orderBy('depart_id')->orderBy('id')->get();
    }

    protected function getViewData(): array
    {
        $reprenables = $this->reprenables();
        $imminents = self::imminents();
        $suivi = SuiviReprises::lignes();
        $aFaire = ListeRemboursements::aFaire();

        return [
            'seuil' => (int) config('cotatrans.seuil_maintien_pourcent', 50),
            'jours' => self::JOURS,
            'imminents' => $imminents,
            'fusions' => app(FusionnerDeparts::class)->propositions($imminents->pluck('depart')),
            'suivi' => $suivi,
            'bilan' => SuiviReprises::bilan($suivi),
            'reprenables' => $reprenables->pluck('id'),
            'reprises' => ['places' => (int) $reprenables->where('reprise_reponse', null)->sum('quantite'), 'attente' => (int) $reprenables->filter->enReprise()->sum('quantite')],
            'personnes' => (int) $aFaire->sum('places'),
            'montant' => (int) $aFaire->sum('montant'),
            'oublies' => $this->surPage ? QuestionRemboursement::oubliesPossibles() : [],
            'confirmesClient' => $this->surPage ? QuestionRemboursement::confirmes() : collect(),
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
        $parDepart = Reservation::whereIn('depart_id', $departs->pluck('id'))->where(fn ($q) => $q->where(fn ($w) => $w->attendues())->orWhere(fn ($w) => $w->enReprise()))->get()->groupBy('depart_id');

        return $departs->map(function (Depart $d) use ($parDepart, $seuil) {
            $r = $parDepart->get($d->id, collect());
            $payees = $r->where('statut', ReservationStatus::Payee);
            $comptees = (int) (PaiementJourJ::compteDansSeuil() ? $r : $r->filter(fn (Reservation $x) => $x->statut === ReservationStatus::Payee || $x->enReprise()))->sum('quantite');
            $requis = (int) ceil($d->places_total * $seuil / 100);

            return [
                'depart' => $d,
                'comptees' => $comptees,
                'requis' => $requis,
                'manque' => max(0, $requis - $comptees),
                'inscrits' => (int) $r->sum('quantite'),
                'personnes' => (int) $payees->sum('quantite'),
                'montant' => (int) $payees->sum('montant'),
                'attente' => (int) $r->filter->enReprise()->sum('quantite'),
                'clients' => $payees->isEmpty() ? collect() : ListeRemboursements::siAnnule($d->id),
                'decision' => $d->depart_at->copy()->subHours((int) config('cotatrans.seuil_evaluation_heures', 24)),
            ];
        })->filter(fn (array $l) => $l['inscrits'] > 0 && $l['manque'] > 0)->values();
    }
}
