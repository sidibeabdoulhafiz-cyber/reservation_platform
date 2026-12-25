<?php

namespace App\Actions\Departs;

use App\Actions\Reservations\GererPlaces;
use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\PaiementJourJ;
use Illuminate\Support\Facades\DB;

/**
 * Règle du propriétaire : un départ peu rempli n'est JAMAIS annulé automatiquement. L'application le signale à
 * l'administrateur, qui choisit de le maintenir ou de l'annuler. Sans décision, le départ reste maintenu.
 * Aucun argent n'est déplacé ici : on marque « remboursement à faire », l'administrateur rembourse puis le confirme.
 */
class EvaluerSeuil
{
    /**
     * Regarde le remplissage sans toucher aux réservations.
     *
     * @return 'maintenu'|'a_decider'|'ignore'
     */
    public function handle(Depart $depart): string
    {
        return DB::transaction(function () use ($depart) {
            $d = Depart::whereKey($depart->getKey())->lockForUpdate()->firstOrFail();

            if ($d->statut === 'annule' || $d->seuil_evalue_at !== null) {
                return 'ignore';
            }

            $vendues = self::placesComptees($d);
            if ($d->places_total <= 0 || $vendues * 100 < (int) config('cotatrans.seuil_maintien_pourcent', 50) * $d->places_total) {
                return 'a_decider';
            }

            $d->update(['seuil_evalue_at' => now()]);
            Audit::noter('depart.maintenu', "Départ {$d->id} maintenu : {$vendues}/{$d->places_total} places vendues.", $d, ['vendues' => $vendues, 'total' => $d->places_total]);

            return 'maintenu';
        });
    }

    /** L'administrateur garde le départ malgré le peu de places vendues : il n'est plus signalé. */
    public function maintenir(Depart $depart, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);

        return DB::transaction(function () use ($depart, $admin) {
            $d = Depart::whereKey($depart->getKey())->lockForUpdate()->firstOrFail();
            if ($d->statut === 'annule' || $d->seuil_evalue_at !== null) {
                return false;
            }
            $d->update(['seuil_evalue_at' => now()]);
            Audit::noter('depart.maintenu_par_admin', "Départ {$d->id} maintenu par un administrateur.", $d, ['vendues' => self::placesComptees($d), 'total' => $d->places_total], null, $admin);

            return true;
        });
    }

    /**
     * L'administrateur annule le départ : places libérées, billets annulés, clients prévenus, remboursements à faire.
     *
     * @return bool false si le départ était déjà annulé ou déjà parti
     */
    public function annuler(Depart $depart, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);

        return DB::transaction(function () use ($depart, $admin) {
            $d = Depart::whereKey($depart->getKey())->lockForUpdate()->firstOrFail();
            if (! self::annulable($d)) {
                return false;
            }

            $vendues = self::placesComptees($d);
            $aNotifier = collect();
            foreach (Reservation::where('depart_id', $d->id)->whereIn('statut', [
                ReservationStatus::APayer->value, ReservationStatus::EnVerification->value, ReservationStatus::Payee->value,
            ])->lockForUpdate()->get() as $r) {
                $etaitPayee = $r->statut === ReservationStatus::Payee;
                app(GererPlaces::class)->liberer($r);
                $r->billets()->update(['statut' => BilletStatus::Annule]);
                $r->update([
                    'statut' => ReservationStatus::Annulee,
                    'expire_at' => null,
                    'remboursement_a_faire' => $etaitPayee,
                ]);
                if ($etaitPayee || $r->jour_j_at) {
                    $aNotifier->push($r);
                }
            }

            // Clients invités à confirmer : la proposition tombe, ils restent à rembourser et sont prévenus.
            foreach (Reservation::where('depart_id', $d->id)->enReprise()->lockForUpdate()->get() as $r) {
                \App\Actions\Reservations\LeverAnnulation::rendrePlaces($r, null);
                $aNotifier->push($r);
            }

            $d->refresh()->update(['statut' => 'annule', 'annule_at' => now(), 'seuil_evalue_at' => now()]);
            Audit::noter('depart.annule_par_admin', "Départ {$d->id} annulé par un administrateur : {$vendues}/{$d->places_total} places vendues.", $d, [
                'vendues' => $vendues, 'total' => $d->places_total, 'a_rembourser' => $aNotifier->where('remboursement_a_faire', true)->count(),
            ], null, $admin);

            DB::afterCommit(fn () => $aNotifier->each(fn (Reservation $r) => Notifier::departAnnule($r)));

            return true;
        });
    }

    public static function annulable(Depart $d): bool
    {
        return $d->statut !== 'annule' && $d->parti_at === null && $d->depart_at->isFuture();
    }

    /** Ce que l'annulation provoque, dit avant de confirmer. */
    public static function consequences(Depart $d): string
    {
        $r = Reservation::where('depart_id', $d->id)->attendues()->get();
        $payees = $r->where('statut', ReservationStatus::Payee);

        return ($r->isEmpty() ? 'Aucun client confirmé sur ce départ.' : $r->sum('quantite').' personne(s) seront prévenues et leurs billets ne seront plus valables.')
            .' À rembourser : '.number_format((int) $payees->sum('montant'), 0, ',', ' ').' FCFA pour '.$payees->sum('quantite').' personne(s). Cette action ne peut pas être défaite.';
    }

    /** Places payées, et à payer le jour J si le réglage le prévoit. */
    private static function placesComptees(Depart $d): int
    {
        return (int) Reservation::query()->where('depart_id', $d->id)
            ->when(PaiementJourJ::compteDansSeuil(), fn ($q) => $q->attendues(), fn ($q) => $q->where('statut', ReservationStatus::Payee->value))
            ->sum('quantite');
    }
}
