<?php

namespace App\Console\Commands;

use App\Actions\Reservations\GererPlaces;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireReservations extends Command
{
    protected $signature = 'reservations:expirer';

    protected $description = 'Libère les places des réservations à payer dont le délai est dépassé';

    public function handle(GererPlaces $places): int
    {
        $ids = Reservation::query()
            ->where('statut', ReservationStatus::APayer->value)
            ->whereNotNull('expire_at')
            ->where('expire_at', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        $n = 0;

        // Paiement SasPay en cours : on redemande d'abord le statut, pour ne pas libérer la place d'un client
        // qui vient de payer à la dernière seconde (sa réservation passe alors « payée » et n'est pas expirée).
        if (\App\Services\SasPay::estConfigure()) {
            Reservation::whereIn('id', $ids)->whereNotNull('saspay_session_id')->get()
                ->each(fn (Reservation $r) => rescue(fn () => app(\App\Services\SasPay::class)->verifier($r), report: false));
        }

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $places, &$n) {
                $reservation = Reservation::whereKey($id)->lockForUpdate()->first();

                if (! $reservation) {
                    return;
                }

                if ($reservation->statut !== ReservationStatus::APayer) {
                    return;
                }

                if (! $reservation->expire_at || $reservation->expire_at->isFuture()) {
                    return;
                }

                // Paiement le jour J : si le départ a été repoussé, la réservation reste valable jusqu'à la nouvelle date.
                if ($reservation->jour_j_at) {
                    if ($reservation->limiteJourJ()?->isFuture()) {
                        $reservation->update(['expire_at' => $reservation->limiteJourJ()]);

                        return;
                    }
                    $reservation->billets()->update(['statut' => \App\Enums\BilletStatus::Annule->value, 'siege' => null]);
                }

                $places->liberer($reservation);
                $reservation->update([
                    'statut' => ReservationStatus::Expiree,
                    'expire_at' => null,
                ]);
                $n++;
            });
        }

        // Des places se sont peut-être libérées : les groupes en attente d'un véhicule les prennent s'ils tiennent.
        \App\Support\Renfort::enAttente()->distinct()->pluck('depart_id')
            ->each(fn ($id) => rescue(fn () => app(\App\Actions\Departs\GererRenfort::class)->absorber((int) $id)));

        $this->info($n.' réservation(s) expirée(s).');

        return self::SUCCESS;
    }
}
