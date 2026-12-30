<?php

namespace App\Support;

use App\Mail;
use App\Models\Billet;
use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Evenement;
use App\Models\Message;
use App\Models\Reservation;
use App\Models\ReservationVip;
use App\Models\TransportRegulier;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\VoyageGroupe;
use App\Models\Zone;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Mailable;

/**
 * Un exemple de chaque e-mail automatique, avec un client inventé. Rien n'est écrit dans la base :
 * ces réservations n'existent qu'en mémoire, et leurs QR codes sont refusés au contrôle.
 */
final class ExemplesEmails
{
    /** @return array<string, array<string, array{0: string, 1: string}>> groupe => clé => [nom, quand il part] */
    public static function liste(): array
    {
        return [
            'Réservation d’un client' => [
                'reservation' => ['Réservation enregistrée', 'Juste après la réservation, pour payer'],
                'recu' => ['Preuve de paiement reçue', 'Quand le client envoie sa capture'],
                'refuse' => ['Paiement refusé', 'Quand vous refusez un reçu'],
                'billets' => ['Billets avec QR code', 'Quand le paiement est validé, avec les PDF'],
                'veille' => ['Rappel la veille', 'La veille du départ'],
                'depart' => ['Rappel avant le départ', 'Environ 2 heures avant'],
                'arret' => ['Changement de ramassage', 'Quand vous validez un nouvel arrêt'],
            ],
            'Annulation et remboursement' => [
                'annule' => ['Départ annulé', 'Quand vous annulez un départ'],
                'reprise' => ['Voyage maintenu', 'Quand vous levez une annulation'],
                'rembourse' => ['Avez-vous été remboursé ?', 'Quand vous faites le point avec les clients'],
                'preuve' => ['Preuve de remboursement', 'Après une réclamation réglée'],
            ],
            'Devis et contrats' => [
                'groupe_recu' => ['Voyage de groupe : demande reçue', 'Juste après la demande'],
                'groupe_devis' => ['Voyage de groupe : devis', 'Quand vous envoyez le devis'],
                'groupe_confirme' => ['Voyage de groupe : confirmé', 'Après le paiement'],
                'regulier_devis' => ['Personnel ou élèves : devis', 'Quand vous envoyez le devis'],
                'regulier_demarre' => ['Personnel ou élèves : contrat démarré', 'Quand vous démarrez le contrat'],
                'vip_accepte' => ['Transport privé : disponible', 'Quand vous acceptez la demande'],
                'vip_devis' => ['Transport privé : devis', 'Quand vous envoyez le devis'],
            ],
            'Messages du site' => [
                'accuse' => ['Demande de devis bien reçue', 'Juste après le formulaire'],
                'infos' => ['Il nous manque quelques infos', 'Avec « Demander les infos »'],
                'reponse' => ['Réponse avec le prix', 'Avec « Répondre »'],
            ],
            'Compte' => [
                'code' => ['Code de connexion', 'À l’inscription et sur un nouvel appareil'],
                'motdepasse' => ['Mot de passe oublié', 'Quand quelqu’un demande un nouveau mot de passe'],
            ],
            'Reçus par l’équipe' => [
                'equipe_message' => ['Nouvelle demande', 'Quand un client écrit'],
                'equipe_complete' => ['Demande complétée', 'Quand le client ajoute ses réponses'],
                'equipe_departs' => ['Départs à décider', 'Quand un départ est peu rempli'],
                'equipe_vehicule' => ['Véhicule à prévoir', 'Quand un groupe a payé sans véhicule'],
                'equipe_reprise' => ['Réponse d’un client', 'Quand il confirme ou refuse un voyage maintenu'],
                'equipe_securite' => ['Alerte de sécurité', 'Connexion inhabituelle d’un administrateur'],
            ],
        ];
    }

    public static function existe(string $cle): bool
    {
        return collect(self::liste())->contains(fn (array $g) => isset($g[$cle]));
    }

    public static function creer(string $cle): Mailable|ResetPassword
    {
        $r = self::reservation();

        return match ($cle) {
            'reservation' => new Mail\ReservationCreee(self::reservation('a_payer', ['expire_at' => now()->addMinutes(30)])),
            'recu' => new Mail\PaiementRecu($r),
            'refuse' => new Mail\PaiementRefuse(self::reservation('a_payer', ['expire_at' => now()->addMinutes(30)]), 'Le montant sur la capture ne correspond pas'),
            'billets' => new Mail\BilletsConfirmes($r),
            'veille', 'depart' => new Mail\RappelDepart($r, $cle),
            'arret' => new Mail\InfoTrajet($r, 'Votre nouveau point de ramassage', 'votre demande est acceptée. Vous montez à Cocody (Pharmacie Saint-Jean), le '.$r->depart->depart_at->locale('fr')->translatedFormat('l j F').'. Votre billet reste valable.'),
            'annule' => new Mail\DepartAnnule(self::reservation('annulee', ['remboursement_a_faire' => true])),
            'reprise' => new Mail\RepriseVoyage(self::reservation('annulee'), app(\App\Actions\Departs\FusionnerDeparts::class)->rendezVous($r->depart, (int) $r->zone_id)),
            'rembourse' => new Mail\SuiviRemboursement(self::reservation('annulee', ['remboursement_a_faire' => true])),
            'preuve' => new Mail\SuiviRemboursement(self::reservation('annulee', ['rembourse_at' => now()->subDay(), 'rembourse_reference' => 'EXEMPLE-123']), true),
            'groupe_recu' => new Mail\InfoDossierTransport(self::groupe(), 'Demande de voyage de groupe reçue', 'nous avons bien reçu votre demande. Notre équipe prépare votre devis et revient vers vous rapidement.'),
            'groupe_devis' => \App\Actions\Groupes\GererVoyageGroupe::emailDevis(self::groupe(), 350000, 1, 'Car climatisé, péage et carburant compris.'),
            'groupe_confirme' => new Mail\InfoDossierTransport(self::groupe(350000), 'Votre voyage de groupe est confirmé', 'votre voyage est confirmé. Nous vous envoyons bientôt le nom et le numéro de votre chauffeur.'),
            'regulier_devis' => \App\Actions\Groupes\GererTransportRegulier::emailDevis(self::regulier(), 1800000, 1, null, null, 'Un circuit depuis Yopougon, aller à 6 h 30 et retour à 17 h.'),
            'regulier_demarre' => new Mail\InfoDossierTransport(self::regulier(1800000), 'Votre transport régulier démarre', 'votre contrat est en place '.self::regulier()->libellePeriode().'. Retrouvez les véhicules et chauffeurs sur votre page de suivi.'),
            'vip_accepte' => \App\Actions\Vip\GererReservationVip::emailAccepte(self::vip(), 75000, null),
            'vip_devis' => \App\Actions\Vip\GererReservationVip::emailDevis(self::vip(), 75000, 'Van climatisé, chauffeur présent toute la journée.'),
            'accuse' => new Mail\AccuseReception(self::message()),
            'infos' => new Mail\ReponseMessage($m = self::message(false), 'Votre transport « '.$m->evenement.' » : il nous manque quelques infos', DemandeTransport::texteInfos($m), true),
            'reponse' => new Mail\ReponseMessage($m = self::message(), 'Re : '.$m->objet(), \App\Actions\Messages\RepondreMessage::modele($m)),
            'code' => new Mail\CodeVerification(self::client(), '123456'),
            'motdepasse' => new ResetPassword('exemple'),
            'equipe_message' => new Mail\NouveauMessage(self::message()),
            'equipe_complete' => new Mail\NouveauMessage(self::message(), true),
            'equipe_departs' => new Mail\DepartsADecider('Un départ peu rempli à décider', ['Cocody, '.$r->depart->depart_at->format('d/m à H\hi').' : 8 places prises sur 50']),
            'equipe_vehicule' => new Mail\VehiculeAPrevoir('Véhicule supplémentaire à prévoir : Cocody', '6 personnes ont payé et n’ont pas de véhicule (Festival Exemple, réservation '.$r->ref.').'),
            'equipe_reprise' => new Mail\ReponseReprise($r, 'Awa Exemple a confirmé son voyage', $r->ref.', 2 places. Ses QR codes sont valables, plus rien à rembourser.', ['oui' => 2, 'attente' => 1, 'non' => 0]),
            'equipe_securite' => new Mail\AlerteSecurite('Exemple d’alerte', ['Ceci est un exemple : aucune connexion inhabituelle n’a eu lieu.', 'Une vraie alerte vous dit quoi faire si ce n’est pas vous.']),
        };
    }

    private static function client(): User
    {
        return (new User)->forceFill(['name' => 'Awa Exemple', 'email' => 'exemple@cotatrans.invalid', 'tel' => '0700000000']);
    }

    private static function reservation(string $statut = 'payee', array $plus = []): Reservation
    {
        $evt = (new Evenement)->forceFill(['titre' => 'Festival Exemple', 'slug' => 'exemple', 'lieu' => 'Stade FHB', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3)->setTime(18, 0), 'statut' => 'publie']);
        $zone = (new Zone)->forceFill(['id' => 0, 'nom' => 'Cocody', 'ville' => 'Abidjan']);
        $arret = (new DepartZone)->forceFill(['zone_id' => 0, 'ordre' => 1, 'prix' => 5000, 'point_rdv' => 'Pharmacie Saint-Jean', 'heure_ramassage' => '14:00', 'actif' => true])->setRelation('zone', $zone);
        $depart = (new Depart)->forceFill(['id' => 0, 'commune_depart' => 'Cocody', 'depart_at' => now()->addDays(3)->setTime(14, 0), 'retour_at' => now()->addDays(3)->setTime(23, 30), 'places_total' => 50, 'places_reservees' => 32, 'statut' => 'ouvert'])
            ->setRelation('evenement', $evt)->setRelation('tarifs', $arret->newCollection([$arret]))
            ->setRelation('vehicule', (new Vehicule)->forceFill(['nom' => 'Car Exemple', 'couleur' => 'blanc', 'immatriculation' => '0000 EX 01', 'capacite' => 50]));
        $arret->setRelation('depart', $depart);

        $r = (new Reservation)->forceFill(['id' => 0, 'user_id' => 0, 'depart_id' => 0, 'zone_id' => 0, 'ref' => 'CT-EXEMPLE', 'type' => 'transport', 'quantite' => 2, 'prix_unitaire' => 5000, 'montant' => 10000, 'statut' => $statut, ...$plus]);
        $billets = collect(['Awa Exemple', 'Yao Exemple'])->map(fn (string $nom, int $i) => (new Billet)
            ->forceFill(['id' => $i + 1, 'reservation_id' => 0, 'numero' => 'EXEMPLE-NON-VALABLE-'.($i + 1), 'nom_passager' => $nom, 'tel_passager' => null, 'siege' => $i + 11, 'statut' => 'valide'])
            ->setRelation('depart', $depart)->setRelation('typeBillet', null)->setRelation('reservation', $r));

        return $r->setRelation('user', self::client())->setRelation('zone', $zone)->setRelation('depart', $depart)->setRelation('typeBillet', null)
            ->setRelation('reservationVip', null)->setRelation('voyageGroupe', null)->setRelation('billets', $r->newCollection($billets->all()));
    }

    private static function groupe(?int $prix = null): VoyageGroupe
    {
        return (new VoyageGroupe)->forceFill(['ref' => 'GRP-EXEMPLE', 'jeton' => 'exemple', 'ville_depart' => 'Abidjan', 'ville_arrivee' => 'Yamoussoukro', 'aller_retour' => true,
            'aller_at' => now()->addDays(10)->setTime(7, 0), 'retour_at' => now()->addDays(10)->setTime(18, 0), 'nb_personnes' => 45, 'contact_nom' => 'Awa Exemple', 'contact_email' => 'exemple@cotatrans.invalid', 'prix_final' => $prix, 'statut' => 'demande']);
    }

    private static function regulier(?int $prix = null): TransportRegulier
    {
        return (new TransportRegulier)->forceFill(['ref' => 'TRP-EXEMPLE', 'jeton' => 'exemple', 'type_client' => 'entreprise', 'etablissement' => 'Entreprise Exemple', 'commune_etablissement' => 'Plateau', 'effectif' => 30, 'service' => 'matin_soir',
            'jours' => ['lun', 'mar', 'mer', 'jeu', 'ven'], 'date_debut' => now()->addMonth()->startOfMonth(), 'contact_nom' => 'Awa Exemple', 'contact_email' => 'exemple@cotatrans.invalid', 'prix_mensuel' => $prix, 'statut' => 'demande']);
    }

    private static function vip(): ReservationVip
    {
        return (new ReservationVip)->forceFill(['id' => 0, 'ref' => 'VIP-EXEMPLE', 'commune_depart' => 'Cocody', 'destination' => 'Assinie', 'aller_retour' => true, 'depart_at' => now()->addDays(5)->setTime(8, 0), 'nb_personnes' => 6, 'contact_nom' => 'Awa Exemple', 'statut' => 'demande'])
            ->setRelation('user', self::client())->setRelation('categorie', null)->setRelation('evenement', null);
    }

    private static function message(bool $complet = true): Message
    {
        return (new Message)->forceFill(['id' => 0, 'type' => 'organisateur', 'nom' => 'Awa Exemple', 'email' => 'exemple@cotatrans.invalid', 'tel' => '0700000000', 'evenement' => 'Sortie à Assinie', 'date_evenement' => today()->addDays(8), 'lieu' => 'Assinie',
            'participants' => 6, 'type_trajet' => 'aller_retour', 'message' => 'Un van pour 6 personnes, rassemblement à Cocody.', 'statut' => 'nouveau', 'created_at' => now(),
            ...($complet ? ['type_evenement' => 'sortie', 'heure_depart' => '08:00', 'heure_retour' => '18:00', 'points_ramassage' => "Cocody, pharmacie Saint-Jean à 08h00 : 3 personnes\nBingerville, mairie à 08h25 : 1 personne\nMarcory, grand marché à 09h00 : 2 personnes", 'deroulement' => 'Déjeuner puis plage, le chauffeur attend sur place.'] : [])]);
    }
}
