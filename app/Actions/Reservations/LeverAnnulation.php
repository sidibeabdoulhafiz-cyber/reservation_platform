<?php

namespace App\Actions\Reservations;

use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Models\Depart;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « Annuler les annulations » : des clients ont payé, leur départ a été annulé, ils ne sont pas encore remboursés.
 *  1. L'administrateur propose : le départ rouvre, leurs places sont gardées, un e-mail leur demande de confirmer.
 *  2. Le client confirme (ou l'administrateur, s'il l'a eu au téléphone) : les MÊMES billets QR redeviennent valables.
 *  Un client qui refuse libère ses places et reste à rembourser. Rien n'est jamais fait sans l'administrateur.
 */
class LeverAnnulation
{
    public function __construct(private GererPlaces $places) {}

    /** Annulés, payés, pas remboursés, et dont le voyage n'est pas passé. $aPart = false : sans les réservations annulées une par une. */
    public static function possibles(bool $aPart = true): Builder
    {
        return Reservation::query()->where('type', ReservationType::Transport->value)
            ->where('statut', ReservationStatus::Annulee->value)->where('remboursement_a_faire', true)->whereNull('rembourse_at')->whereNull('renfort_at')
            ->whereHas('billets')
            ->whereHas('depart', fn ($q) => $q->where('depart_at', '>', now())->whereNull('parti_at'))
            ->when(! $aPart, fn ($w) => $w->whereNotExists(fn ($q) => $q->from('journal_audit')->where('action', 'reservation.annulee_par_admin')->where('cible_type', 'Reservation')->whereColumn('cible_id', 'reservations.id')));
    }

    /**
     * Rouvre les départs, garde les places et écrit aux clients. Un client déjà prévenu reçoit seulement un rappel.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Reservation>
     */
    public function proposer(array $ids, User $admin): Collection
    {
        abort_unless($admin->estAdmin(), 403);
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($ids, $admin) {
            $this->verrouiller(Reservation::whereIn('id', $ids)->pluck('depart_id'));
            $resas = self::possibles()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $this->refuser(match (true) {
                $ids === [] => 'Choisissez au moins un client.',
                $resas->count() !== count($ids) => 'La situation d’un de ces clients vient de changer. Fermez cette fenêtre et recommencez.',
                default => null,
            });
            foreach ($resas as $r) {
                $this->garderPlaces($r);
                $r->update(['reprise_proposee_at' => now(), 'reprise_reponse' => null, 'reprise_reponse_at' => null, 'reprise_classee_at' => null]);
            }
            Audit::noter('reservation.annulation_levee', $resas->count().' client(s) invités à confirmer leur voyage : '.$resas->pluck('ref')->implode(', '), null,
                ['reservations' => $resas->pluck('id')->all(), 'departs' => $resas->pluck('depart_id')->unique()->values()->all()], null, $admin);
            DB::afterCommit(fn () => $resas->each(fn (Reservation $r) => rescue(fn () => Notifier::repriseProposee($r->fresh()))));

            return $resas;
        }, 3);
    }

    /**
     * Les billets redeviennent valables. $admin est vide quand c'est le client qui confirme avec son lien.
     *
     * @return 'ok'|'deja'|'rembourse'|'passe'|'indisponible'
     */
    public function confirmer(Reservation $reservation, ?User $admin = null): string
    {
        abort_if($admin && ! $admin->estAdmin(), 403);

        return DB::transaction(function () use ($reservation, $admin) {
            $this->verrouiller(collect([Reservation::whereKey($reservation->getKey())->value('depart_id')]));
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
            if ($r->statut === ReservationStatus::Payee) {
                return 'deja';
            }
            if ($r->rembourse_at || ! $r->remboursement_a_faire) {
                return 'rembourse';
            }
            if (! $r->depart || $r->depart->parti_at || $r->depart->depart_at->isPast()) {
                return $admin && $this->maintenirApresDepart($r, $admin) ? 'ok' : 'passe';
            }
            // Sans administrateur, il faut une proposition en cours (le client peut encore changer un « non » en « oui »).
            if (! self::possibles()->whereKey($r->id)->exists() || (! $admin && (! ($r->enReprise() || $r->reprise_reponse === 'non') || $r->depart->statut === 'annule'))) {
                return 'indisponible';
            }
            $billets = $r->billets()->orderByDesc('id')->limit($r->quantite)->get()->sortBy('id')->values();
            if ($billets->count() < $r->quantite) {
                return 'indisponible';
            }
            try {
                DB::transaction(fn () => $this->garderPlaces($r));
            } catch (ValidationException) {
                return 'indisponible';
            }
            $sieges = $this->places->siegesLibres($r->depart()->first(), $billets->count());
            // siegesLibres vient de vider les sièges des billets annulés : relire, sinon un siège identique ne serait pas réécrit.
            $billets->each(fn ($b, $i) => $b->refresh()->update(['statut' => BilletStatus::Valide, 'depart_id' => $r->depart_id, 'siege' => $sieges[$i]]));
            $r->update(['statut' => ReservationStatus::Payee, 'remboursement_a_faire' => false, 'expire_at' => null,
                'reprise_proposee_at' => $r->reprise_proposee_at ?? now(), 'reprise_reponse' => $admin ? 'admin' : 'oui', 'reprise_reponse_at' => now(),
                'reprise_classee_at' => $admin ? now() : null]);
            Audit::noter('reservation.reactivee', 'Billets réactivés : '.$r->ref.($admin ? ' (par un administrateur)' : ' (confirmé par le client)'), $r, ['places' => $r->quantite], null, $admin);
            DB::afterCommit(function () use ($r, $admin) {
                rescue(fn () => Notifier::billetsConfirmes($r->fresh(['user', 'billets'])));
                $admin || rescue(fn () => Notifier::repriseReponse($r->fresh(['user', 'depart']), true));
            });

            return 'ok';
        }, 3);
    }

    /** Annulation levée, départ passé et pas annulé : le client a voyagé. L'administrateur le sort de « À rembourser », sans message au client. */
    public static function voyageFait(Reservation $r): bool
    {
        $d = $r->depart;

        return $r->type === ReservationType::Transport && $r->statut === ReservationStatus::Annulee && $r->remboursement_a_faire && ! $r->rembourse_at && ! $r->renfort_at
            && $d && $d->statut !== 'annule' && ($d->parti_at || $d->depart_at->isPast());
    }

    /** $admin est vide quand c'est le client qui dit avoir voyagé. */
    public function maintenirApresDepart(Reservation $r, ?User $admin): bool
    {
        $billets = $r->billets()->orderByDesc('id')->limit($r->quantite)->get();
        if (! self::voyageFait($r) || $billets->count() < $r->quantite) {
            return false;
        }
        if (! $r->enReprise()) {
            // Car déjà plein sur le papier : le voyage est fait, on ne bloque pas pour autant.
            rescue(fn () => DB::transaction(fn () => $this->places->bloquer($r)), report: false);
        }
        // Valables pour le retour.
        $billets->each(fn ($b) => $b->update(['statut' => BilletStatus::Valide, 'depart_id' => $r->depart_id]));
        $r->update(['statut' => ReservationStatus::Payee, 'remboursement_a_faire' => false, 'expire_at' => null, 'reprise_proposee_at' => $r->reprise_proposee_at ?? now(),
            'reprise_reponse' => $admin ? 'admin' : 'oui', 'reprise_reponse_at' => now(), 'reprise_classee_at' => now(),
            // On sait déjà qu'il a voyagé : ne pas le lui redemander si son QR code n'a pas été scanné.
            'absence_client' => $r->absence_client ?? 'voyage', 'absence_client_at' => $r->absence_client_at ?? now(), 'absence_question_at' => $r->absence_question_at ?? now()]);
        Audit::noter('reservation.reactivee', 'Voyage maintenu, rien à rembourser : '.$r->ref, $r, ['places' => $r->quantite, 'montant' => (int) $r->montant], null, $admin);

        return true;
    }

    /** « Voyage maintenu » : les clients qui ont confirmé sortent de la page Remboursements. Leur réservation ne change pas. */
    public function classer(User $admin, ?int $id = null): int
    {
        abort_unless($admin->estAdmin(), 403);

        return Reservation::where('statut', ReservationStatus::Payee->value)->whereIn('reprise_reponse', ['oui', 'admin'])->whereNull('reprise_classee_at')
            ->when($id !== null, fn ($q) => $q->whereKey($id))->toBase()->update(['reprise_classee_at' => now()]);
    }

    /** Le client préfère être remboursé : ses places sont libérées, il reste dans « À rembourser ». */
    public function decliner(Reservation $reservation): bool
    {
        return DB::transaction(function () use ($reservation) {
            $this->verrouiller(collect([Reservation::whereKey($reservation->getKey())->value('depart_id')]));
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
            if (! $r->enReprise()) {
                return false;
            }
            self::rendrePlaces($r, 'non');
            Audit::noter('reservation.reprise_refusee', 'Le client préfère être remboursé : '.$r->ref, $r, ['montant' => (int) $r->montant]);
            DB::afterCommit(fn () => rescue(fn () => Notifier::repriseReponse($r->fresh(['user', 'depart']), false)));

            return true;
        }, 3);
    }

    /** Fin d'une proposition sans voyage : refus, remboursement, ou départ annulé de nouveau. */
    public static function rendrePlaces(Reservation $r, ?string $reponse): void
    {
        if (! $r->enReprise()) {
            return;
        }
        app(GererPlaces::class)->liberer($r);
        $r->update($reponse ? ['reprise_reponse' => $reponse, 'reprise_reponse_at' => now()] : ['reprise_proposee_at' => null]);
    }

    private function garderPlaces(Reservation $r): void
    {
        $d = Depart::findOrFail($r->depart_id);
        if ($d->statut === 'annule') {
            // Sans événement Eloquent : seuls les clients concernés reçoivent un message. Le départ sera de nouveau signalé s'il est peu rempli.
            $d->forceFill(['statut' => 'ouvert', 'annule_at' => null, 'seuil_evalue_at' => null])->saveQuietly();
        }
        if ($r->enReprise()) {
            return;   // places déjà gardées
        }
        try {
            $this->places->bloquer($r);
        } catch (ValidationException) {
            $this->refuser('Il ne reste plus assez de places dans le départ '.$d->nom.' pour '.$r->ref.'.');
        }
    }

    private function verrouiller(Collection $departIds): void
    {
        Depart::whereIn('id', $departIds->filter()->unique())->orderBy('id')->lockForUpdate()->get();
    }

    private function refuser(?string $motif): void
    {
        if ($motif) {
            throw ValidationException::withMessages(['reprise' => $motif]);
        }
    }
}
