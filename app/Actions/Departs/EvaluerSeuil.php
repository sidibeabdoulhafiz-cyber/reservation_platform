<?php

namespace App\Actions\Departs;

use App\Actions\Reservations\GererPlaces;
use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\Reservation;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\PaiementJourJ;
use Illuminate\Support\Facades\DB;

/**
 * Règle du propriétaire : le voyage est maintenu si au moins X % des places sont vendues (payées, et à payer le jour J
 * si le réglage le prévoit),
 * sinon il est annulé et tous les clients payeurs sont à rembourser.
 * Aucun argent n'est déplacé ici : on marque « remboursement à faire », l'administrateur rembourse puis le confirme.
 */
class EvaluerSeuil
{
    /** @return 'maintenu'|'annule'|'ignore' */
    public function handle(Depart $depart): string
    {
        return DB::transaction(function () use ($depart) {
            $d = Depart::whereKey($depart->getKey())->lockForUpdate()->firstOrFail();

            if ($d->statut === 'annule' || $d->seuil_evalue_at !== null) {
                return 'ignore';
            }

            $payees = Reservation::query()->where('depart_id', $d->id)
                ->when(PaiementJourJ::compteDansSeuil(), fn ($q) => $q->attendues(), fn ($q) => $q->where('statut', ReservationStatus::Payee->value));
            $vendues = (int) (clone $payees)->sum('quantite');
            $seuil = (int) config('cotatrans.seuil_maintien_pourcent', 50);

            if ($d->places_total > 0 && $vendues * 100 >= $seuil * $d->places_total) {
                $d->update(['seuil_evalue_at' => now()]);
                Audit::noter('depart.maintenu', "Départ {$d->id} maintenu : {$vendues}/{$d->places_total} places vendues.", $d, ['vendues' => $vendues, 'total' => $d->places_total]);

                return 'maintenu';
            }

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

            $d->update(['statut' => 'annule', 'annule_at' => now(), 'seuil_evalue_at' => now()]);
            Audit::noter('depart.annule_seuil', "Départ {$d->id} annulé : {$vendues}/{$d->places_total} places vendues (seuil {$seuil} %).", $d, [
                'vendues' => $vendues, 'total' => $d->places_total, 'a_rembourser' => $aNotifier->where('remboursement_a_faire', true)->count(),
            ]);

            DB::afterCommit(fn () => $aNotifier->each(fn (Reservation $r) => Notifier::departAnnule($r)));

            return 'annule';
        });
    }
}
