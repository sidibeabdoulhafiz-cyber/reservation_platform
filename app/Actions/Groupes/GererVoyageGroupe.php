<?php

namespace App\Actions\Groupes;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Enums\StatutVoyageGroupe;
use App\Models\Reservation;
use App\Mail\InfoDossierTransport;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\VoyageGroupe;
use App\Support\Audit;
use App\Support\Codes;
use App\Support\Notifier;
use App\Support\TransportGroupe;
use App\Support\TransportVip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Toutes les étapes d'un voyage de groupe de ville en ville, côté client et côté équipe.
 *
 * Demande → devis envoyé → devis accepté (en attente de paiement) → confirmé → terminé.
 * Le paiement en ligne réutilise le circuit existant (SasPay / Wave) : chaque versement est une réservation de type « groupe ».
 * L'équipe peut aussi confirmer un voyage réglé hors ligne (virement, espèces, facture).
 */
class GererVoyageGroupe
{
    public const PERSONNES_MIN = 5;

    public const PERSONNES_MAX = 1000;

    /** @param array{ville_depart:string, lieu_depart:?string, ville_arrivee:string, lieu_arrivee:?string, aller_at:string, aller_retour:bool, retour_at:?string, nb_personnes:int, motif:?string, besoins:?string, organisation:?string, contact_nom:string, contact_tel:string, contact_email:?string} $d */
    public function demander(?User $user, array $d, ?string $ip = null): VoyageGroupe
    {
        abort_if($user && ! $user->actif, 403);

        $cle = 'demande-groupe:'.($user?->id ?? $ip ?? 'anonyme');
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw ValidationException::withMessages(['groupe' => 'Vous avez déjà envoyé plusieurs demandes. Réessayez dans une heure ou contactez-nous.']);
        }

        $depart = trim($d['ville_depart']);
        $arrivee = trim($d['ville_arrivee']);
        // Une équipe peut aller à un stade de sa propre ville : les deux lieux suffisent alors à décrire le trajet.
        $memeVille = mb_strtolower($depart) === mb_strtolower($arrivee);
        if ($memeVille && ($d['motif'] ?? '') === 'sport') {
            if (trim((string) ($d['lieu_depart'] ?? '')) === '' || trim((string) ($d['lieu_arrivee'] ?? '')) === '') {
                throw ValidationException::withMessages(['ville_arrivee' => 'Pour un trajet dans la même ville, indiquez le lieu de départ et le stade ou la salle.']);
            }
        } elseif ($memeVille) {
            throw ValidationException::withMessages(['ville_arrivee' => 'La destination doit être différente de la ville de départ.']);
        }
        $personnes = (int) $d['nb_personnes'];
        if ($personnes < self::PERSONNES_MIN || $personnes > self::PERSONNES_MAX) {
            throw ValidationException::withMessages(['nb_personnes' => 'Un voyage de groupe compte de '.self::PERSONNES_MIN.' à '.self::PERSONNES_MAX.' personnes.']);
        }
        $aller = Carbon::parse($d['aller_at']);
        if ($aller->lt(now()->addDay())) {
            throw ValidationException::withMessages(['aller_at' => 'Le départ doit être dans 24 heures au moins, le temps de préparer les véhicules.']);
        }
        $allerRetour = (bool) ($d['aller_retour'] ?? false);
        $retour = $allerRetour && ! empty($d['retour_at']) ? Carbon::parse($d['retour_at']) : null;
        if ($retour && $retour->lte($aller)) {
            throw ValidationException::withMessages(['retour_at' => 'Le retour doit être après l’aller.']);
        }

        RateLimiter::hit($cle, 3600);

        $groupe = VoyageGroupe::create([
            'ref' => Codes::groupe(),
            'jeton' => TransportGroupe::jeton(),
            'user_id' => $user?->id,
            'ville_depart' => $depart,
            'lieu_depart' => $d['lieu_depart'] ?? null,
            'ville_arrivee' => $arrivee,
            'lieu_arrivee' => $d['lieu_arrivee'] ?? null,
            'aller_at' => $aller,
            'aller_retour' => $allerRetour,
            'retour_at' => $retour,
            'nb_personnes' => $personnes,
            'motif' => isset(TransportGroupe::MOTIFS[$d['motif'] ?? '']) ? $d['motif'] : null,
            'besoins' => $d['besoins'] ?? null,
            'organisation' => $d['organisation'] ?? null,
            'contact_nom' => trim($d['contact_nom']),
            'contact_tel' => trim($d['contact_tel']),
            'contact_email' => $d['contact_email'] ?? $user?->email,
            'statut' => StatutVoyageGroupe::Demande,
        ]);

        Audit::noter('groupe.demande', 'Demande de voyage de groupe '.$groupe->ref, $groupe, ['trajet' => $groupe->trajet(), 'personnes' => $personnes], null, $user);
        Notifier::dossier($groupe, 'Demande de voyage de groupe reçue', 'nous avons bien reçu votre demande. Notre équipe prépare votre devis et revient vers vous rapidement. Gardez le lien ci-dessous pour suivre votre demande.');
        Notifier::dossierEquipe($groupe, 'Nouvelle demande de voyage de groupe', $groupe->contact_nom.' ('.$groupe->contact_tel.') demande un voyage de groupe : '.$groupe->trajet().', '.$personnes.' personnes.');

        return $groupe;
    }

    public function envoyerDevis(VoyageGroupe $g, int $prix, ?int $nbVehicules, ?string $message, User $admin): void
    {
        $this->exigerStatut($g, [StatutVoyageGroupe::Demande, StatutVoyageGroupe::DevisEnvoye, StatutVoyageGroupe::AttentePaiement]);
        if ($g->montantPaye() > 0 || $g->paiementEnCours()) {
            throw ValidationException::withMessages(['groupe' => 'Un paiement est déjà commencé : le devis ne peut plus changer.']);
        }
        $this->exigerPrix($prix);
        $g->update([
            'prix_final' => $prix,
            'nb_vehicules' => $nbVehicules ?: $g->nb_vehicules,
            'statut' => StatutVoyageGroupe::DevisEnvoye,
            'message_client' => $message,
            'devis_at' => now(),
        ]);
        Audit::noter('groupe.devis', 'Devis de voyage de groupe envoyé '.$g->ref, $g, ['prix' => $prix], null, $admin);
        $e = self::emailDevis($g, $prix, $nbVehicules, $message);
        Notifier::dossier($g, $e->titre, $e->texte);
    }

    /** E-mail du devis, sans rien enregistrer. */
    public static function emailDevis(VoyageGroupe $g, int $prix, ?int $nbVehicules, ?string $message): InfoDossierTransport
    {
        return new InfoDossierTransport((clone $g)->forceFill(['prix_final' => $prix, 'nb_vehicules' => $nbVehicules ?: $g->nb_vehicules]), 'Votre devis de voyage de groupe',
            'voici notre proposition : '.TransportGroupe::fcfa($prix).'.'.($message ? ' '.$message : '').' Acceptez-la depuis votre lien de suivi pour réserver.');
    }

    /** E-mail d'annulation, sans rien enregistrer. */
    public static function emailAnnulation(VoyageGroupe $g, ?string $motif): InfoDossierTransport
    {
        return new InfoDossierTransport($g, 'Voyage de groupe annulé', 'votre voyage de groupe '.$g->ref.' est annulé.'.($motif ? ' Motif : '.$motif.'.' : '')
            .($g->montantPaye() > 0 ? ' Les sommes versées vous seront remboursées.' : ''));
    }

    /** Le client accepte le devis depuis son lien de suivi : il peut payer. */
    public function accepterDevis(VoyageGroupe $g, ?User $client = null): void
    {
        $this->exigerStatut($g, [StatutVoyageGroupe::DevisEnvoye]);
        if ($g->aller_at->isPast()) {
            throw ValidationException::withMessages(['groupe' => 'La date du voyage est passée. Contactez-nous.']);
        }
        $g->update(['statut' => StatutVoyageGroupe::AttentePaiement, 'accepte_at' => now()]);
        Audit::noter('groupe.devis_accepte', 'Devis accepté par le client '.$g->ref, $g, ['prix' => (int) $g->prix_final], null, $client);
        Notifier::dossierEquipe($g, 'Devis de voyage de groupe accepté', $g->contact_nom.' a accepté le devis '.$g->ref.' ('.TransportGroupe::fcfa((int) $g->prix_final).').');
    }

    /** Règlement reçu hors ligne (virement, espèces, bon de commande) : l'équipe confirme le voyage. */
    public function confirmer(VoyageGroupe $g, User $admin, ?string $note = null): void
    {
        $this->exigerStatut($g, [StatutVoyageGroupe::DevisEnvoye, StatutVoyageGroupe::AttentePaiement]);
        if (! $g->prix_final) {
            throw ValidationException::withMessages(['groupe' => 'Envoyez d’abord un devis.']);
        }
        $g->update(['statut' => StatutVoyageGroupe::Confirme, 'confirme_at' => now(), 'accepte_at' => $g->accepte_at ?? now(),
            'note_admin' => trim(($g->note_admin ? $g->note_admin."\n" : '').($note ? 'Confirmation : '.$note : '')) ?: null]);
        Audit::noter('groupe.confirme', 'Voyage de groupe confirmé '.$g->ref, $g, [], $note, $admin);
        Notifier::dossier($g, 'Votre voyage de groupe est confirmé', 'votre voyage '.$g->trajet().' du '.$g->aller_at->locale('fr')->translatedFormat('j F à H\hi').' est confirmé. Nous vous communiquons les véhicules et chauffeurs avant le départ.');
    }

    /**
     * Crée (ou reprend) la ligne de paiement : « total », « acompte » ou « solde ». Montant toujours calculé ici.
     * Le client doit être connecté ; un voyage demandé sans compte est rattaché au compte qui paie.
     */
    public function creerPaiement(VoyageGroupe $g, User $client, string $choix = 'total'): Reservation
    {
        abort_unless($client->actif, 403);
        if ($g->user_id && $g->user_id !== $client->id) {
            throw ValidationException::withMessages(['groupe' => 'Ce voyage est rattaché à un autre compte. Connectez-vous avec le compte utilisé pour la demande.']);
        }

        return DB::transaction(function () use ($g, $client, $choix) {
            $g = VoyageGroupe::whereKey($g->id)->lockForUpdate()->firstOrFail();
            if (! $g->peutPayer()) {
                throw ValidationException::withMessages(['groupe' => 'Ce voyage n’attend pas de paiement.']);
            }
            if (! $g->user_id) {
                $g->update(['user_id' => $client->id]);
            }

            $enCours = $g->paiementEnCours();
            if ($enCours?->statut === ReservationStatus::EnVerification) {
                throw ValidationException::withMessages(['groupe' => 'Un reçu est en cours de vérification. Patientez quelques minutes.']);
            }

            $acompte = $g->montantAcompte();
            [$nature, $montant] = match (true) {
                $choix === 'acompte' && $acompte !== null => ['acompte', $acompte],
                $g->montantPaye() > 0 => ['solde', $g->resteAPayer()],
                default => ['total', $g->resteAPayer()],
            };

            if ($enCours && $enCours->nature_paiement === $nature && (int) $enCours->montant === $montant && $enCours->expire_at?->isFuture()) {
                return $enCours;
            }
            if ($enCours) {
                $enCours->update(['statut' => ReservationStatus::Annulee, 'expire_at' => null]);
            }

            $limite = $g->aller_at->copy()->subHour();
            $expire = now()->addHours(TransportVip::delaiPaiementHeures());
            $expire = $expire->gt($limite) ? $limite : $expire;
            $expire = $expire->lt(now()->addMinutes(30)) ? now()->addMinutes(30) : $expire;

            return Reservation::create([
                'ref' => Codes::reservation(),
                'user_id' => $client->id,
                'type' => ReservationType::Groupe,
                'voyage_groupe_id' => $g->id,
                'nature_paiement' => $nature,
                'quantite' => 1,
                'passagers' => [$g->contact_nom],
                'prix_unitaire' => $montant,
                'montant' => $montant,
                'statut' => ReservationStatus::APayer,
                'expire_at' => $expire,
            ]);
        });
    }

    /** Appelé quand un paiement de groupe est validé (SasPay ou reçu Wave contrôlé), dans la même transaction. */
    public function apresPaiement(Reservation $paiement): void
    {
        $g = VoyageGroupe::whereKey($paiement->voyage_groupe_id)->lockForUpdate()->first();
        if (! $g || $g->statut->estFinal()) {
            return;
        }
        if ($g->statut === StatutVoyageGroupe::AttentePaiement) {
            $g->statut = StatutVoyageGroupe::Confirme;
            $g->confirme_at = now();
            $g->save();
        }
    }

    /**
     * Remplace les véhicules et chauffeurs affectés. Refuse un véhicule ou un chauffeur déjà pris sur le créneau
     * (car, transport privé, autre voyage de groupe), un doublon, ou une capacité totale insuffisante.
     *
     * @param  list<array{vehicule_id:?int, conducteur_id:?int, note:?string}>  $lignes
     */
    public function affecter(VoyageGroupe $g, array $lignes, User $admin): void
    {
        if ($g->statut->estFinal()) {
            throw ValidationException::withMessages(['affectations' => 'Ce voyage est '.mb_strtolower($g->statut->getLabel()).'.']);
        }
        $lignes = array_values(array_filter($lignes, fn ($l) => ! empty($l['vehicule_id']) || ! empty($l['conducteur_id'])));
        $erreurs = [];
        $vehiculesVus = [];
        $chauffeursVus = [];
        $places = 0;
        foreach ($lignes as $l) {
            $vehicule = ! empty($l['vehicule_id']) ? Vehicule::find((int) $l['vehicule_id']) : null;
            if ($vehicule) {
                if (in_array($vehicule->id, $vehiculesVus, true)) {
                    $erreurs[] = $vehicule->nom.' est indiqué deux fois.';
                }
                $vehiculesVus[] = $vehicule->id;
                $places += (int) $vehicule->capacite;
                if ($c = TransportVip::conflitsVehicule($vehicule, $g->debutOccupation(), $g->finOccupation(), null, $g->id)) {
                    $erreurs[] = $vehicule->nom.' : '.implode(' ; ', $c).'.';
                }
            }
            $conducteur = ! empty($l['conducteur_id']) ? User::find((int) $l['conducteur_id']) : null;
            if ($conducteur) {
                if (in_array($conducteur->id, $chauffeursVus, true)) {
                    $erreurs[] = $conducteur->name.' est indiqué deux fois.';
                }
                $chauffeursVus[] = $conducteur->id;
                if ($c = TransportVip::conflitsConducteur($conducteur, $g->debutOccupation(), $g->finOccupation(), null, $g->id)) {
                    $erreurs[] = $conducteur->name.' '.implode(' ; ', $c).'.';
                }
            }
        }
        if ($vehiculesVus && $places < $g->nb_personnes) {
            $erreurs[] = 'Les véhicules choisis offrent '.$places.' places pour '.$g->nb_personnes.' personnes : ajoutez un véhicule.';
        }
        if ($erreurs) {
            throw ValidationException::withMessages(['affectations' => implode(' ', $erreurs)]);
        }

        DB::transaction(function () use ($g, $lignes) {
            $g->affectations()->delete();
            foreach ($lignes as $l) {
                $g->affectations()->create([
                    'vehicule_id' => ! empty($l['vehicule_id']) ? (int) $l['vehicule_id'] : null,
                    'conducteur_id' => ! empty($l['conducteur_id']) ? (int) $l['conducteur_id'] : null,
                    'note' => ! empty($l['note']) ? mb_substr(trim($l['note']), 0, 150) : null,
                ]);
            }
            $g->update(['nb_vehicules' => count($lignes) ?: $g->nb_vehicules]);
        });

        $g->load('affectations.vehicule', 'affectations.conducteur');
        Audit::noter('groupe.affectation', 'Véhicules / chauffeurs affectés '.$g->ref, $g, [
            'vehicules' => $g->affectations->map(fn ($a) => $a->vehicule?->nom)->filter()->values()->all(),
            'chauffeurs' => $g->affectations->map(fn ($a) => $a->conducteur?->name)->filter()->values()->all(),
        ], null, $admin);
        if ($g->statut === StatutVoyageGroupe::Confirme && $g->affectations->isNotEmpty()) {
            Notifier::dossier($g, 'Vos véhicules sont prêts', 'les véhicules et chauffeurs de votre voyage sont désignés : '
                .$g->affectations->map(fn ($a) => trim(($a->vehicule?->nom ?? 'Véhicule').($a->conducteur ? ' avec '.$a->conducteur->name.($a->conducteur->tel ? ' ('.$a->conducteur->tel.')' : '') : '')))->implode(', ').'.');
        }
    }

    public function terminer(VoyageGroupe $g, User $admin): void
    {
        $this->exigerStatut($g, [StatutVoyageGroupe::Confirme]);
        $g->update(['statut' => StatutVoyageGroupe::Termine, 'termine_at' => now()]);
        Audit::noter('groupe.termine', 'Voyage de groupe terminé '.$g->ref, $g, [], null, $admin);
    }

    /**
     * Annulation par l'équipe (motif obligatoire) ou par le client depuis son lien, tant que rien n'est payé.
     * Les paiements non aboutis sont annulés ; l'argent déjà reçu est signalé « Remboursement à faire ».
     */
    public function annuler(VoyageGroupe $g, ?User $acteur, ?string $motif = null, bool $parClient = false): void
    {
        if ($g->statut->estFinal()) {
            return;
        }
        if ($parClient && ($g->montantPaye() > 0 || $g->paiementEnCours()?->statut === ReservationStatus::EnVerification || $g->statut === StatutVoyageGroupe::Confirme)) {
            throw ValidationException::withMessages(['groupe' => 'Votre voyage est déjà réglé ou confirmé : contactez-nous pour l’annuler.']);
        }

        DB::transaction(function () use ($g, $acteur, $motif) {
            $g->paiements()->where('statut', ReservationStatus::APayer->value)->update(['statut' => ReservationStatus::Annulee->value, 'expire_at' => null]);
            $paye = $g->paiements()->whereIn('statut', [ReservationStatus::Payee->value, ReservationStatus::EnVerification->value])->get();
            $paye->each(fn (Reservation $r) => $r->update(['remboursement_a_faire' => true]));
            $g->update(['statut' => StatutVoyageGroupe::Annule, 'annule_at' => now(), 'motif_annulation' => $motif]);
            Audit::noter('groupe.annule', 'Voyage de groupe annulé '.$g->ref, $g, ['a_rembourser' => (int) $paye->sum('montant')], $motif, $acteur);
        });

        $e = self::emailAnnulation($g, $motif);
        Notifier::dossier($g, $e->titre, $e->texte);
        if ($parClient) {
            Notifier::dossierEquipe($g, 'Voyage de groupe annulé par le client', $g->contact_nom.' a annulé sa demande '.$g->ref.'.');
        }
    }

    private function exigerStatut(VoyageGroupe $g, array $statuts): void
    {
        if (! in_array($g->statut, $statuts, true)) {
            throw ValidationException::withMessages(['groupe' => 'Action impossible : le voyage est « '.$g->statut->getLabel().' ».']);
        }
    }

    private function exigerPrix(int $prix): void
    {
        if ($prix < 1000 || $prix > 100_000_000) {
            throw ValidationException::withMessages(['prix_final' => 'Indiquez un prix entre 1 000 et 100 000 000 FCFA.']);
        }
    }
}
