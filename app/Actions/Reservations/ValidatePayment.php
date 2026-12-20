<?php

namespace App\Actions\Reservations;

use App\Enums\BilletStatus;
use App\Enums\PaiementStatus;
use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Models\Billet;
use App\Models\Paiement;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\Codes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ValidatePayment
{
    public function handle(Paiement $paiement, User $admin, ?int $placesAValider = null): Reservation
    {
        abort_unless($admin->estAdmin(), 403);

        return $this->valider($paiement, $admin, $placesAValider);
    }

    /** Cœur de la validation. $admin = null quand c'est le prestataire de paiement (SasPay) qui confirme. */
    public function valider(Paiement $paiement, ?User $admin, ?int $placesAValider = null): Reservation
    {
        return DB::transaction(function () use ($paiement, $admin, $placesAValider) {
            $lockedPaiement = Paiement::whereKey($paiement->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedPaiement->statut !== PaiementStatus::EnVerification) {
                throw ValidationException::withMessages([
                    'paiement' => 'Ce paiement a déjà été traité.',
                ]);
            }

            $reservation = Reservation::whereKey($lockedPaiement->reservation_id)->lockForUpdate()->firstOrFail();

            if ($reservation->statut !== ReservationStatus::EnVerification) {
                throw ValidationException::withMessages([
                    'paiement' => 'Cette réservation n\'est plus en vérification.',
                ]);
            }

            $dejaValide = $reservation->paiements()
                ->where('statut', PaiementStatus::Valide->value)
                ->exists();

            if ($dejaValide) {
                throw ValidationException::withMessages([
                    'paiement' => 'Un paiement a déjà été validé pour cette réservation.',
                ]);
            }

            $maxPaye = (int) $lockedPaiement->quantite_deduite;
            $demande = $placesAValider ?? min($maxPaye, (int) $reservation->quantite);

            if ($demande < 1 || $demande > $maxPaye) {
                throw ValidationException::withMessages([
                    'places' => 'Vous ne pouvez valider qu\'entre 1 et '.$maxPaye.' place(s) d\'après le montant déclaré.',
                ]);
            }

            $places = app(GererPlaces::class);

            if ($demande < $reservation->quantite) {
                $places->liberer($reservation, $reservation->quantite - $demande);
                $reservation->quantite = $demande;
                $reservation->montant = $reservation->prix_unitaire * $demande;
            }

            if ($demande > $reservation->quantite) {
                $extra = $demande - $reservation->quantite;
                $places->bloquer($reservation, $extra);
                $reservation->quantite = $demande;
                $reservation->montant = $reservation->prix_unitaire * $demande;
            }

            if ($reservation->type === ReservationType::Vip) {
                // Transport privé : pas de billet QR ; la réservation VIP passe « confirmée ».
                app(\App\Actions\Vip\GererReservationVip::class)->apresPaiement($reservation);
            } elseif ($reservation->type === ReservationType::Groupe) {
                // Voyage de groupe : pas de billet QR ; le voyage passe « confirmé ».
                app(\App\Actions\Groupes\GererVoyageGroupe::class)->apresPaiement($reservation);
            } else {
                $this->emettreBillets($reservation);
            }

            $reservation->statut = ReservationStatus::Payee;
            $reservation->expire_at = null;
            $reservation->save();

            $lockedPaiement->update([
                'statut' => PaiementStatus::Valide,
                'verifie_par' => $admin?->id,
                'verifie_at' => now(),
            ]);

            Audit::noter('paiement.valide', 'Paiement validé pour la réservation '.$reservation->ref, $lockedPaiement, [
                'reservation_id' => $reservation->id,
                'montant' => (int) $reservation->montant,
                'places' => (int) $reservation->quantite,
            ], null, $admin);

            return $reservation->fresh(['billets']);
        });
    }

    /** Émet les billets manquants. Une réservation « à payer le jour J » a déjà les siens : ils sont gardés (même QR code). */
    public function emettreBillets(Reservation $reservation): void
    {
        $deja = $reservation->billets()->where('statut', '!=', BilletStatus::Annule->value)->orderBy('id')->get();
        $deja->slice((int) $reservation->quantite)->each(fn (Billet $b) => $b->update(['statut' => BilletStatus::Annule, 'siege' => null]));
        $aEmettre = (int) $reservation->quantite - $deja->count();
        if ($aEmettre < 1) {
            return;
        }

        $prefixe = $reservation->type->prefixBillet();
        $sieges = [];

        if ($reservation->type === ReservationType::Transport) {
            $pris = Billet::query()
                ->where('depart_id', $reservation->depart_id)
                ->whereNotNull('siege')
                ->lockForUpdate()
                ->pluck('siege')
                ->all();

            $occupes = array_flip($pris);
            $depart = $reservation->depart()->lockForUpdate()->first();
            $capacite = (int) ($depart?->places_total ?? 0);

            for ($s = 1; $s <= $capacite && count($sieges) < $aEmettre; $s++) {
                if (! isset($occupes[$s])) {
                    $sieges[] = $s;
                }
            }

            if (count($sieges) < $aEmettre) {
                throw ValidationException::withMessages([
                    'places' => 'Impossible d\'attribuer assez de sièges sur ce véhicule.',
                ]);
            }
        }

        $noms = $reservation->nomsPassagers();

        for ($i = $deja->count(); $i < $reservation->quantite; $i++) {
            $reservation->billets()->create([
                'numero' => Codes::billet($prefixe),
                'depart_id' => $reservation->depart_id,
                'type_billet_id' => $reservation->type_billet_id,
                'siege' => $sieges[$i - $deja->count()] ?? null,
                'nom_passager' => $noms[$i] ?? $reservation->user?->name,
                'statut' => BilletStatus::Valide,
            ]);
        }
    }
}
