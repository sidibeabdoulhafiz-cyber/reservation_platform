<?php

namespace App\Actions\Reservations;

use App\Enums\ControlePaiement;
use App\Enums\PaiementStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Services\SasPay;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** L'agent a reçu l'argent à la montée : la réservation entière passe « payée », avec le nom de l'agent et le moyen. */
class EncaisserJourJ
{
    public const MOYENS = ['especes' => 'Espèces', 'mobile' => 'Mobile money'];

    public function handle(Reservation $reservation, User $agent, string $moyen): Reservation
    {
        abort_unless($agent->peutScanner(), 403);
        abort_unless(isset(self::MOYENS[$moyen]), 422);

        // Le client vient peut-être de payer en ligne : on redemande à SasPay pour ne pas encaisser deux fois.
        if ($reservation->saspay_session_id) {
            rescue(fn () => app(SasPay::class)->verifier($reservation), report: false);
        }

        return DB::transaction(function () use ($reservation, $agent, $moyen) {
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if (! $r->aEncaisser()) {
                throw ValidationException::withMessages(['encaisser' => $r->statut === ReservationStatus::Payee
                    ? 'Cette réservation est déjà payée : n’encaissez rien.'
                    : 'Cette réservation n’est pas à encaisser.']);
            }

            $p = $r->paiements()->create([
                'transaction_id' => 'JJ_'.$r->ref,
                'montant_declare' => (int) $r->montant,
                'montant_attendu' => (int) $r->montant,
                'quantite_deduite' => (int) $r->quantite,
                'controle' => ControlePaiement::Conforme,
                'capture_path' => 'jour_j',
                'capture_hash' => hash('sha256', 'jour_j:'.$r->ref),
                'statut' => PaiementStatus::EnVerification,
                'fournisseur' => 'jour_j_'.$moyen,
            ]);
            $r->update(['statut' => ReservationStatus::EnVerification]);
            $payee = app(ValidatePayment::class)->valider($p, null);
            $p->update(['verifie_par' => $agent->id]);
            Audit::noter('paiement.encaisse_jour_j', 'Encaissé à la montée ('.self::MOYENS[$moyen].') : '.$r->ref, $p, ['montant' => (int) $r->montant], null, $agent);

            return $payee;
        });
    }
}
