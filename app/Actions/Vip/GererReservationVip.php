<?php

namespace App\Actions\Vip;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Enums\StatutVip;
use App\Models\CategorieVip;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\ReservationVip;
use App\Mail\InfoVip;
use App\Models\User;
use App\Models\Vehicule;
use App\Support\Audit;
use App\Support\Codes;
use App\Support\Notifier;
use App\Support\TransportVip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Toutes les étapes d'une réservation de transport privé, côté client et côté équipe.
 *
 * Demande → (validation de l'équipe ou devis) → en attente de paiement → confirmée → véhicule affecté → terminée.
 * Le paiement réutilise le circuit existant : chaque paiement (total, acompte, solde) est une réservation de type « vip ».
 */
class GererReservationVip
{
    /** @param array{categorie_vip_id:int, evenement_id:?int, commune_depart:string, adresse_depart:?string, destination:string, depart_at:string, aller_retour:bool, retour_at:?string, heures_dispo:?int, nb_personnes:int, besoins:?string, contact_nom:string, contact_tel:string, contact_email:?string} $d */
    public function demander(User $user, array $d): ReservationVip
    {
        abort_unless($user->actif, 403);
        abort_unless(TransportVip::actif(), 404);

        $cle = 'demande-vip:'.$user->id;
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw ValidationException::withMessages(['vip' => 'Vous avez déjà envoyé plusieurs demandes. Réessayez dans une heure ou contactez-nous.']);
        }

        $categorie = CategorieVip::query()->where('actif', true)->find((int) $d['categorie_vip_id']);
        if (! $categorie) {
            throw ValidationException::withMessages(['categorie_vip_id' => 'Choisissez un type de véhicule.']);
        }
        $personnes = (int) $d['nb_personnes'];
        if ($personnes < 1 || $personnes > $categorie->places_max) {
            throw ValidationException::withMessages(['nb_personnes' => 'Ce véhicule accueille '.$categorie->places_max.' personne(s) au maximum. Choisissez un véhicule plus grand.']);
        }
        $depart = Carbon::parse($d['depart_at']);
        if ($depart->lt(now()->addHours(2))) {
            throw ValidationException::withMessages(['depart_at' => 'Le départ doit être dans 2 heures au moins.']);
        }
        $retour = ! empty($d['aller_retour']) && ! empty($d['retour_at']) ? Carbon::parse($d['retour_at']) : null;
        if ($retour && $retour->lte($depart)) {
            throw ValidationException::withMessages(['retour_at' => 'Le retour doit être après le départ.']);
        }
        $evenement = ! empty($d['evenement_id']) ? Evenement::find((int) $d['evenement_id']) : null;
        $heures = ! empty($d['heures_dispo']) ? max(1, min(24, (int) $d['heures_dispo'])) : null;
        $allerRetour = (bool) ($d['aller_retour'] ?? false);

        $prix = TransportVip::tarif($categorie, $d['commune_depart'], $evenement, $allerRetour, $heures);

        RateLimiter::hit($cle, 3600);

        $vip = new ReservationVip([
            'ref' => Codes::vip(),
            'user_id' => $user->id,
            'evenement_id' => $evenement?->id,
            'categorie_vip_id' => $categorie->id,
            'commune_depart' => trim($d['commune_depart']),
            'adresse_depart' => $d['adresse_depart'] ?? null,
            'destination' => trim($d['destination']),
            'depart_at' => $depart,
            'aller_retour' => $allerRetour,
            'retour_at' => $retour,
            'heures_dispo' => $heures,
            'nb_personnes' => $personnes,
            'besoins' => $d['besoins'] ?? null,
            'contact_nom' => trim($d['contact_nom']),
            'contact_tel' => trim($d['contact_tel']),
            'contact_email' => $d['contact_email'] ?? $user->email,
            'prix_estime' => $prix,
        ]);

        // Prix connu, véhicule libre et validation automatique : le client peut payer tout de suite.
        $libre = TransportVip::vehiculesDisponibles($categorie, $vip->debutOccupation(), $vip->finOccupation(), $personnes)->isNotEmpty();
        $vip->statut = match (true) {
            $prix === null => StatutVip::Demande,
            TransportVip::validationRequise() || ! $libre => StatutVip::AttenteConfirmation,
            default => StatutVip::AttentePaiement,
        };
        if ($vip->statut === StatutVip::AttentePaiement) {
            $vip->prix_final = $prix;
        }
        $vip->save();

        Audit::noter('vip.demande', 'Demande de transport privé '.$vip->ref, $vip, ['prix_estime' => $prix, 'statut' => $vip->statut->value], null, $user);
        Notifier::vip($vip, 'Demande de transport privé reçue', match ($vip->statut) {
            StatutVip::AttentePaiement => 'votre transport privé est disponible. Réglez '.self::fcfa((int) $vip->prix_final).' pour le confirmer.',
            StatutVip::Demande => 'nous avons bien reçu votre demande. Notre équipe prépare votre devis et revient vers vous rapidement.',
            default => 'nous avons bien reçu votre demande. Notre équipe vérifie la disponibilité du véhicule et vous confirme le tarif rapidement.',
        });
        Notifier::vipEquipe($vip);

        return $vip;
    }

    /** L'équipe accepte la demande au prix indiqué : le client peut payer. */
    public function confirmer(ReservationVip $vip, int $prix, ?string $message, User $admin): void
    {
        $this->exigerStatut($vip, [StatutVip::Demande, StatutVip::AttenteConfirmation, StatutVip::DevisEnvoye]);
        $this->exigerPrix($prix);
        $vip->update(['prix_final' => $prix, 'statut' => StatutVip::AttentePaiement, 'message_client' => $message ?: $vip->message_client]);
        Audit::noter('vip.acceptee', 'Transport privé accepté '.$vip->ref, $vip, ['prix' => $prix], null, $admin);
        $e = self::emailAccepte($vip, $prix, $message);
        Notifier::vip($vip, $e->titre, $e->texte);
    }

    /** E-mails du transport privé, sans rien enregistrer. */
    public static function emailAccepte(ReservationVip $vip, int $prix, ?string $message): InfoVip
    {
        return new InfoVip((clone $vip)->forceFill(['prix_final' => $prix]), 'Votre transport privé est disponible', 'votre demande est acceptée. Réglez '.self::fcfa($prix).' pour confirmer votre véhicule.'.($message ? ' Message de l’équipe : '.$message : ''));
    }

    public static function emailDevis(ReservationVip $vip, int $prix, ?string $message): InfoVip
    {
        return new InfoVip((clone $vip)->forceFill(['prix_final' => $prix]), 'Votre devis de transport privé', 'voici notre proposition : '.self::fcfa($prix).'.'.($message ? ' '.$message : '').' Acceptez-la depuis votre espace pour réserver.');
    }

    public static function emailAnnulation(ReservationVip $vip, ?string $motif): InfoVip
    {
        return new InfoVip($vip, 'Transport privé annulé', 'votre réservation de transport privé '.$vip->ref.' est annulée.'.($motif ? ' Motif : '.$motif.'.' : '')
            .($vip->montantPaye() > 0 ? ' Les sommes versées vous seront remboursées.' : ''));
    }

    public function envoyerDevis(ReservationVip $vip, int $prix, ?string $message, User $admin): void
    {
        $this->exigerStatut($vip, [StatutVip::Demande, StatutVip::AttenteConfirmation, StatutVip::DevisEnvoye]);
        $this->exigerPrix($prix);
        $vip->update(['prix_final' => $prix, 'statut' => StatutVip::DevisEnvoye, 'message_client' => $message]);
        Audit::noter('vip.devis', 'Devis de transport privé envoyé '.$vip->ref, $vip, ['prix' => $prix], null, $admin);
        $e = self::emailDevis($vip, $prix, $message);
        Notifier::vip($vip, $e->titre, $e->texte);
    }

    public function accepterDevis(ReservationVip $vip, User $client): void
    {
        abort_unless($vip->user_id === $client->id, 403);
        $this->exigerStatut($vip, [StatutVip::DevisEnvoye]);
        if ($vip->depart_at->isPast()) {
            throw ValidationException::withMessages(['vip' => 'La date du déplacement est passée.']);
        }
        $vip->update(['statut' => StatutVip::AttentePaiement]);
        Audit::noter('vip.devis_accepte', 'Devis accepté par le client '.$vip->ref, $vip, ['prix' => (int) $vip->prix_final], null, $client);
    }

    /**
     * Crée (ou reprend) la ligne de paiement à régler : « total », « acompte » ou « solde ».
     * Le montant est toujours calculé ici, côté serveur.
     */
    public function creerPaiement(ReservationVip $vip, User $client, string $choix = 'total'): Reservation
    {
        abort_unless($vip->user_id === $client->id && $client->actif, 403);

        return DB::transaction(function () use ($vip, $client, $choix) {
            $vip = ReservationVip::whereKey($vip->id)->lockForUpdate()->firstOrFail();
            if (! $vip->peutPayer()) {
                throw ValidationException::withMessages(['vip' => 'Cette réservation n’attend pas de paiement.']);
            }

            $enCours = $vip->paiementEnCours();
            if ($enCours?->statut === ReservationStatus::EnVerification) {
                throw ValidationException::withMessages(['vip' => 'Un reçu est en cours de vérification. Patientez quelques minutes.']);
            }

            $acompte = $vip->montantAcompte();
            [$nature, $montant] = match (true) {
                $choix === 'acompte' && $acompte !== null => ['acompte', $acompte],
                $vip->montantPaye() > 0 => ['solde', $vip->resteAPayer()],
                default => ['total', $vip->resteAPayer()],
            };

            if ($enCours && $enCours->nature_paiement === $nature && (int) $enCours->montant === $montant && $enCours->expire_at?->isFuture()) {
                return $enCours;
            }
            // Un autre montant demandé : l'ancienne ligne non payée est annulée (aucune place n'est bloquée en VIP).
            if ($enCours) {
                $enCours->update(['statut' => ReservationStatus::Annulee, 'expire_at' => null]);
            }

            $limite = $vip->depart_at->copy()->subHour();
            $expire = now()->addHours(TransportVip::delaiPaiementHeures());
            $expire = $expire->gt($limite) ? $limite : $expire;
            $expire = $expire->lt(now()->addMinutes(30)) ? now()->addMinutes(30) : $expire;

            return Reservation::create([
                'ref' => Codes::reservation(),
                'user_id' => $client->id,
                'type' => ReservationType::Vip,
                'reservation_vip_id' => $vip->id,
                'nature_paiement' => $nature,
                'quantite' => 1,
                'passagers' => [$vip->contact_nom],
                'prix_unitaire' => $montant,
                'montant' => $montant,
                'statut' => ReservationStatus::APayer,
                'expire_at' => $expire,
            ]);
        });
    }

    /** Appelé quand un paiement VIP est validé (SasPay ou reçu Wave contrôlé), dans la même transaction. */
    public function apresPaiement(Reservation $paiement): void
    {
        $vip = ReservationVip::whereKey($paiement->reservation_vip_id)->lockForUpdate()->first();
        if (! $vip || $vip->statut->estFinal()) {
            return;
        }
        if ($vip->statut === StatutVip::AttentePaiement) {
            $vip->statut = $vip->vehicule_id ? StatutVip::VehiculeAffecte : StatutVip::Confirmee;
            $vip->confirme_at = now();
            $vip->save();
        }
    }

    /** Affecte véhicule et chauffeur, en refusant toute affectation incompatible (créneau déjà pris, capacité). */
    public function affecter(ReservationVip $vip, ?int $vehiculeId, ?int $conducteurId, User $admin): void
    {
        if ($vip->statut->estFinal()) {
            throw ValidationException::withMessages(['vehicule_id' => 'Cette réservation est '.mb_strtolower($vip->statut->getLabel()).'.']);
        }
        $erreurs = [];
        $vehicule = $vehiculeId ? Vehicule::find($vehiculeId) : null;
        if ($vehicule) {
            if ($vehicule->capacite < $vip->nb_personnes) {
                $erreurs['vehicule_id'] = $vehicule->nom.' n’a que '.$vehicule->capacite.' places pour '.$vip->nb_personnes.' personnes.';
            } elseif ($c = TransportVip::conflitsVehicule($vehicule, $vip->debutOccupation(), $vip->finOccupation(), $vip->id)) {
                $erreurs['vehicule_id'] = $vehicule->nom.' : '.implode(' ; ', $c).'.';
            }
        }
        $conducteur = $conducteurId ? User::find($conducteurId) : null;
        if ($conducteur && ($c = TransportVip::conflitsConducteur($conducteur, $vip->debutOccupation(), $vip->finOccupation(), $vip->id))) {
            $erreurs['conducteur_id'] = $conducteur->name.' '.implode(' ; ', $c).'.';
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }

        $vip->vehicule_id = $vehicule?->id;
        $vip->conducteur_id = $conducteur?->id;
        if ($vehicule && $vip->statut === StatutVip::Confirmee) {
            $vip->statut = StatutVip::VehiculeAffecte;
        } elseif (! $vehicule && $vip->statut === StatutVip::VehiculeAffecte) {
            $vip->statut = StatutVip::Confirmee;
        }
        $vip->save();

        Audit::noter('vip.affectation', 'Véhicule / chauffeur affectés '.$vip->ref, $vip, ['vehicule' => $vehicule?->nom, 'chauffeur' => $conducteur?->name], null, $admin);
        if ($vehicule && $vip->statut === StatutVip::VehiculeAffecte) {
            Notifier::vip($vip, 'Votre véhicule est prêt', 'votre véhicule est réservé : '.$vehicule->nom.($vehicule->marque_modele ? ' ('.$vehicule->marque_modele.')' : '')
                .($conducteur ? ', avec '.$conducteur->name.' au volant'.($conducteur->tel ? ' ('.$conducteur->tel.')' : '') : '').'.');
        }
    }

    public function terminer(ReservationVip $vip, User $admin): void
    {
        $this->exigerStatut($vip, [StatutVip::Confirmee, StatutVip::VehiculeAffecte]);
        $vip->update(['statut' => StatutVip::Terminee, 'termine_at' => now()]);
        Audit::noter('vip.terminee', 'Transport privé terminé '.$vip->ref, $vip, [], null, $admin);
    }

    /**
     * Annulation par l'équipe (motif obligatoire) ou par le client tant qu'il n'a rien payé.
     * Les paiements non aboutis sont annulés ; l'argent déjà reçu est signalé « Remboursement à faire ».
     */
    public function annuler(ReservationVip $vip, User $acteur, ?string $motif = null): void
    {
        $estClient = ! $acteur->estAdmin();
        abort_if($estClient && $vip->user_id !== $acteur->id, 403);
        if ($vip->statut->estFinal()) {
            return;
        }
        if ($estClient && $vip->montantPaye() > 0) {
            throw ValidationException::withMessages(['vip' => 'Un paiement a déjà été reçu : contactez-nous pour annuler.']);
        }

        DB::transaction(function () use ($vip, $acteur, $motif) {
            $vip->paiements()->where('statut', ReservationStatus::APayer->value)->update(['statut' => ReservationStatus::Annulee->value, 'expire_at' => null]);
            $paye = $vip->paiements()->whereIn('statut', [ReservationStatus::Payee->value, ReservationStatus::EnVerification->value])->get();
            $paye->each(fn (Reservation $r) => $r->update(['remboursement_a_faire' => true]));
            $vip->update(['statut' => StatutVip::Annulee, 'annule_at' => now(), 'motif_annulation' => $motif]);
            Audit::noter('vip.annulee', 'Transport privé annulé '.$vip->ref, $vip, ['a_rembourser' => (int) $paye->sum('montant')], $motif, $acteur);
        });

        $e = self::emailAnnulation($vip, $motif);
        Notifier::vip($vip, $e->titre, $e->texte);
    }

    private function exigerStatut(ReservationVip $vip, array $statuts): void
    {
        if (! in_array($vip->statut, $statuts, true)) {
            throw ValidationException::withMessages(['vip' => 'Action impossible : la réservation est « '.$vip->statut->getLabel().' ».']);
        }
    }

    private function exigerPrix(int $prix): void
    {
        if ($prix < 1000 || $prix > 10_000_000) {
            throw ValidationException::withMessages(['prix_final' => 'Indiquez un prix entre 1 000 et 10 000 000 FCFA.']);
        }
    }

    public static function fcfa(int $v): string
    {
        return number_format($v, 0, ',', ' ').' FCFA';
    }
}
