<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\TypeBillet;
use App\Models\User;
use App\Support\Codes;
use App\Support\Renfort;
use App\Support\Tarification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class CreateReservation
{
    /** Nombre maximum de réservations NON PAYÉES en même temps (elles bloquent des places). Les réservations payées sont illimitées. */
    public static function maxAPayer(): int
    {
        return max(1, (int) Setting::get('max_reservations_a_payer', 10));
    }

    public function handle(User $user, array $choix): Reservation
    {
        if (! $user->actif) {
            throw ValidationException::withMessages([
                'reservation' => 'Ce compte est désactivé. Contactez l\'organisation.',
            ]);
        }

        if ((string) Setting::get('site_ouvert', '1') !== '1') {
            throw ValidationException::withMessages([
                'reservation' => 'Les réservations sont fermées pour le moment.',
            ]);
        }

        $cle = 'reserver:'.$user->id;
        if (RateLimiter::tooManyAttempts($cle, 8)) {
            throw ValidationException::withMessages([
                'reservation' => 'Trop de tentatives. Attendez une minute avant de réessayer.',
            ]);
        }
        RateLimiter::hit($cle, 60);

        // Anti double clic : une seule création à la fois par personne (verrou de 10 secondes).
        $verrou = Cache::lock('creation-reservation:'.$user->id, 10);
        if (! $verrou->get()) {
            throw ValidationException::withMessages([
                'reservation' => 'Votre réservation est déjà en cours de création. Patientez un instant.',
            ]);
        }

        try {
            return $this->creer($user, $choix);
        } finally {
            $verrou->release();
        }
    }

    private function creer(User $user, array $choix): Reservation
    {
        return DB::transaction(function () use ($user, $choix) {
            // Un rechargement ou un double clic (quelques secondes) ne crée pas de doublon : on renvoie la réservation identique.
            // Au-delà, le client peut volontairement refaire la même réservation (ex. pour d'autres personnes).
            $doublon = $user->reservations()
                ->where('statut', ReservationStatus::APayer->value)
                ->where('type', $choix['type'])
                ->where('quantite', (int) $choix['quantite'])
                // Le groupe a pu être placé dans un autre véhicule du même départ.
                ->when($choix['type'] === ReservationType::Transport->value,
                    fn ($q) => $q->whereIn('depart_id', Renfort::famille((int) $choix['depart_id'])), fn ($q) => $q->whereNull('depart_id'))
                ->where('zone_id', $choix['type'] === ReservationType::Transport->value ? (int) $choix['zone_id'] : null)
                ->where('type_billet_id', $choix['type'] === ReservationType::Transport->value ? null : (int) $choix['type_billet_id'])
                ->where('created_at', '>=', now()->subSeconds(20))
                ->latest('id')
                ->first();

            // Même commande, mais pour d'autres personnes : ce n'est pas un double clic.
            if ($doublon && isset($choix['pour_tiers'])
                && $doublon->passagers !== $this->passagers($choix['passagers'] ?? [], (int) $choix['quantite'], $choix['pour_tiers'] ? null : $user)) {
                $doublon = null;
            }

            if ($doublon) {
                return $doublon;
            }

            $enCours = $user->reservations()
                ->where('statut', ReservationStatus::APayer->value)
                ->lockForUpdate()
                ->count();

            if ($enCours >= self::maxAPayer()) {
                throw ValidationException::withMessages([
                    'reservation' => 'Vous avez déjà '.$enCours.' réservations à payer. Payez-en ou annulez-en une (page « Mes réservations ») pour en faire une nouvelle.',
                ]);
            }

            $renfort = false;
            $type = ReservationType::from($choix['type']);
            $quantite = (int) $choix['quantite'];

            if ($type === ReservationType::Transport) {
                [$depart, $tarif] = $this->offreTransport((int) $choix['depart_id'], (int) $choix['zone_id'], isset($choix['evenement_id']) ? (int) $choix['evenement_id'] : null);
                $this->verifierQuantite($quantite, (int) $depart->max_par_commande, 'places');
                // Prix recalculé ici, côté serveur (promotion en cours comprise), puis figé dans la réservation.
                $calcul = Tarification::pour($tarif, $depart);
                $prix = $calcul['prix'];
                // Pas assez de places : autre véhicule du même départ s'il y en a un, sinon le groupe attend un véhicule supplémentaire.
                if ($quantite > $depart->placesRestantes()) {
                    if ($autre = Renfort::autreVehicule($depart, (int) $tarif->zone_id, (int) $prix, $quantite)) {
                        $depart = $autre;
                    } else {
                        $renfort = $depart->accepteRenfort();
                    }
                }
                $payload = [
                    'depart_id' => $depart->id,
                    'zone_id' => $tarif->zone_id,
                    'type_billet_id' => null,
                    'prix_initial' => $calcul['promotion'] ? $calcul['prix_initial'] : null,
                    'promotion_id' => $calcul['promotion']?->id,
                ];
            } else {
                $offre = $this->offreBillet((int) $choix['type_billet_id'], isset($choix['evenement_id']) ? (int) $choix['evenement_id'] : null);
                $this->verifierQuantite($quantite, (int) $offre->max_par_commande, 'billets');
                $prix = (int) $offre->prix;
                $payload = [
                    'depart_id' => null,
                    'zone_id' => null,
                    'type_billet_id' => $offre->id,
                ];
            }

            $pourTiers = (bool) ($choix['pour_tiers'] ?? false);
            $reservation = $user->reservations()->create([
                ...$payload,
                'ref' => Codes::reservation(),
                'type' => $type,
                'quantite' => $quantite,
                'passagers' => $this->passagers($choix['passagers'] ?? [], $quantite, $pourTiers ? null : $user),
                'passagers_tel' => $this->telephones($choix['telephones'] ?? [], $quantite, $pourTiers),
                'pour_tiers' => $pourTiers,
                'prix_unitaire' => $prix,
                'montant' => $prix * $quantite,
                'statut' => ReservationStatus::APayer,
                'renfort_at' => $renfort ? now() : null,
                'expire_at' => now()->addMinutes((int) Setting::get('delai_paiement_min', 30)),
            ]);

            app(GererPlaces::class)->bloquer($reservation);

            return $reservation;
        });
    }

    /** @return array{0: Depart, 1: DepartZone} */
    private function offreTransport(int $departId, int $zoneId, ?int $evenementId = null): array
    {
        $depart = Depart::query()
            ->with(['evenement', 'itineraire'])
            ->whereKey($departId)
            ->lockForUpdate()
            ->first();

        // Le départ doit appartenir à l'événement de la page : un événement privé ne se réserve que depuis son lien.
        if (! $depart || $depart->statut !== 'ouvert' || $depart->evenement?->statut !== 'publie'
            || ($evenementId !== null && (int) $depart->evenement_id !== $evenementId)) {
            throw ValidationException::withMessages([
                'depart_id' => 'Ce départ n\'est plus disponible.',
            ]);
        }

        $tarif = DepartZone::query()
            ->where('depart_id', $depart->id)
            ->where('zone_id', $zoneId)
            ->where('actif', true)
            ->first();

        if (! $tarif) {
            throw ValidationException::withMessages([
                'zone_id' => 'Cette zone n\'est pas desservie pour ce départ.',
            ]);
        }

        return [$depart, $tarif];
    }

    private function offreBillet(int $typeBilletId, ?int $evenementId = null): TypeBillet
    {
        $offre = TypeBillet::query()
            ->with('evenement')
            ->whereKey($typeBilletId)
            ->lockForUpdate()
            ->first();

        if (! $offre || ! $offre->enVente() || $offre->evenement?->statut !== 'publie'
            || ($evenementId !== null && (int) $offre->evenement_id !== $evenementId)) {
            throw ValidationException::withMessages([
                'type_billet_id' => 'Cette catégorie de billet n\'est plus en vente.',
            ]);
        }

        return $offre;
    }

    private function verifierQuantite(int $quantite, int $max, string $mot): void
    {
        if ($quantite < 1 || $quantite > $max) {
            throw ValidationException::withMessages([
                'quantite' => 'Choisissez entre 1 et '.$max.' '.$mot.' par commande.',
            ]);
        }
    }

    /**
     * Noms des passagers (invités sans compte autorisés). Un nom par place, 120 caractères max.
     *
     * @return list<string>
     */
    private function passagers(mixed $saisis, int $quantite, ?User $payeur): array
    {
        $saisis = array_values(is_array($saisis) ? $saisis : []);
        $noms = [];

        for ($i = 0; $i < $quantite; $i++) {
            $nom = trim(strip_tags((string) ($saisis[$i] ?? '')));
            $nom = mb_substr(preg_replace('/\s+/u', ' ', $nom) ?? '', 0, 120);
            $noms[] = $nom !== '' ? $nom : ($i === 0 && $payeur ? $payeur->name : 'Passager '.($i + 1));
        }

        return $noms;
    }

    /**
     * Numéros WhatsApp des invités (facultatifs), un par place. Celui de l'acheteur est sur son compte.
     *
     * @return list<?string>|null
     */
    private function telephones(mixed $saisis, int $quantite, bool $pourTiers): ?array
    {
        $saisis = array_values(is_array($saisis) ? $saisis : []);
        $tels = [];
        for ($i = 0; $i < $quantite; $i++) {
            $tel = preg_replace('/[^\d+]/', '', (string) ($saisis[$i] ?? '')) ?? '';
            $tels[] = ($i > 0 || $pourTiers) && preg_match('/^\+?\d{8,15}$/', $tel) ? $tel : null;
        }

        return array_filter($tels) ? $tels : null;
    }
}
