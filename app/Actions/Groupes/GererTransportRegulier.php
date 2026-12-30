<?php

namespace App\Actions\Groupes;

use App\Enums\StatutTransportRegulier;
use App\Models\TransportRegulier;
use App\Mail\InfoDossierTransport;
use App\Models\User;
use App\Models\Vehicule;
use App\Support\Audit;
use App\Support\Codes;
use App\Support\Notifier;
use App\Support\TransportGroupe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Transport régulier des élèves, des étudiants ou du personnel à Abidjan.
 *
 * Demande → devis (prix mensuel) → devis accepté → contrat en cours → terminé.
 * Le règlement se fait sur facture (hors ligne) ; l'équipe affecte un ou plusieurs véhicules et chauffeurs.
 */
class GererTransportRegulier
{
    /** @param array{type_client:string, etablissement:string, commune_etablissement:string, adresse_etablissement:?string, zones:array, effectif:int, jours:array, service:string, heure_arrivee:?string, heure_depart:?string, date_debut:string, date_fin:?string, besoins:?string, contact_nom:string, contact_fonction:?string, contact_tel:string, contact_email:string} $d */
    public function demander(?User $user, array $d, ?string $ip = null): TransportRegulier
    {
        abort_if($user && ! $user->actif, 403);

        $cle = 'demande-regulier:'.($user?->id ?? $ip ?? 'anonyme');
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw ValidationException::withMessages(['regulier' => 'Vous avez déjà envoyé plusieurs demandes. Réessayez dans une heure ou contactez-nous.']);
        }
        if (! isset(TransportGroupe::TYPES_CLIENT[$d['type_client'] ?? ''])) {
            throw ValidationException::withMessages(['type_client' => 'Choisissez le type d’établissement.']);
        }
        $jours = array_values(array_intersect(array_keys(TransportGroupe::JOURS), (array) ($d['jours'] ?? [])));
        if ($jours === []) {
            throw ValidationException::withMessages(['jours' => 'Cochez au moins un jour.']);
        }
        $debut = Carbon::parse($d['date_debut'])->startOfDay();
        if ($debut->lt(today())) {
            throw ValidationException::withMessages(['date_debut' => 'La date de début doit être aujourd’hui ou plus tard.']);
        }
        $fin = ! empty($d['date_fin']) ? Carbon::parse($d['date_fin'])->startOfDay() : null;
        if ($fin && $fin->lte($debut)) {
            throw ValidationException::withMessages(['date_fin' => 'La date de fin doit être après la date de début.']);
        }
        $zones = array_values(array_unique(array_filter(array_map(fn ($z) => mb_substr(trim(strip_tags((string) $z)), 0, 60), (array) ($d['zones'] ?? [])))));
        if ($zones === []) {
            throw ValidationException::withMessages(['zones' => 'Indiquez au moins une commune ou un quartier de ramassage.']);
        }

        RateLimiter::hit($cle, 3600);

        $t = TransportRegulier::create([
            'ref' => Codes::regulier(),
            'jeton' => TransportGroupe::jeton(),
            'user_id' => $user?->id,
            'type_client' => $d['type_client'],
            'etablissement' => trim($d['etablissement']),
            'commune_etablissement' => trim($d['commune_etablissement']),
            'adresse_etablissement' => $d['adresse_etablissement'] ?? null,
            'zones' => array_slice($zones, 0, 20),
            'effectif' => (int) $d['effectif'],
            'jours' => $jours,
            'service' => isset(TransportGroupe::SERVICES[$d['service'] ?? '']) ? $d['service'] : 'matin_soir',
            'heure_arrivee' => $d['heure_arrivee'] ?: null,
            'heure_depart' => $d['heure_depart'] ?: null,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'besoins' => $d['besoins'] ?? null,
            'contact_nom' => trim($d['contact_nom']),
            'contact_fonction' => $d['contact_fonction'] ?? null,
            'contact_tel' => trim($d['contact_tel']),
            'contact_email' => trim($d['contact_email']),
            'statut' => StatutTransportRegulier::Demande,
        ]);

        Audit::noter('regulier.demande', 'Demande de transport régulier '.$t->ref, $t, ['etablissement' => $t->etablissement, 'effectif' => $t->effectif], null, $user);
        Notifier::dossier($t, 'Demande de transport régulier reçue', 'nous avons bien reçu votre demande pour '.$t->etablissement.'. Notre équipe étudie les trajets et vous envoie un devis rapidement. Gardez le lien ci-dessous pour suivre votre demande.');
        Notifier::dossierEquipe($t, 'Nouvelle demande de transport régulier', $t->contact_nom.' ('.$t->contact_tel.') demande un transport '.mb_strtolower($t->libelleService()).' pour '.$t->etablissement.' ('.$t->effectif.' personnes).');

        return $t;
    }

    public function envoyerDevis(TransportRegulier $t, int $prixMensuel, ?int $nbVehicules, ?string $dateDebut, ?string $dateFin, ?string $message, User $admin): void
    {
        $this->exigerStatut($t, [StatutTransportRegulier::Demande, StatutTransportRegulier::DevisEnvoye, StatutTransportRegulier::Accepte]);
        if ($prixMensuel < 1000 || $prixMensuel > 500_000_000) {
            throw ValidationException::withMessages(['prix_mensuel' => 'Indiquez un prix mensuel entre 1 000 et 500 000 000 FCFA.']);
        }
        $debut = $dateDebut ? Carbon::parse($dateDebut) : $t->date_debut;
        $fin = $dateFin ? Carbon::parse($dateFin) : $t->date_fin;
        if ($fin && $fin->lte($debut)) {
            throw ValidationException::withMessages(['date_fin' => 'La date de fin doit être après la date de début.']);
        }
        $t->update([
            'prix_mensuel' => $prixMensuel,
            'nb_vehicules' => $nbVehicules ?: $t->nb_vehicules,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'statut' => StatutTransportRegulier::DevisEnvoye,
            'message_client' => $message,
            'devis_at' => now(),
            'accepte_at' => null,
        ]);
        Audit::noter('regulier.devis', 'Devis de transport régulier envoyé '.$t->ref, $t, ['prix_mensuel' => $prixMensuel], null, $admin);
        $e = self::emailDevis($t, $prixMensuel, $nbVehicules, $dateDebut, $dateFin, $message);
        Notifier::dossier($t, $e->titre, $e->texte);
    }

    /** E-mail du devis, sans rien enregistrer. */
    public static function emailDevis(TransportRegulier $t, int $prixMensuel, ?int $nbVehicules, ?string $dateDebut, ?string $dateFin, ?string $message): InfoDossierTransport
    {
        $t = (clone $t)->forceFill(['prix_mensuel' => $prixMensuel, 'nb_vehicules' => $nbVehicules ?: $t->nb_vehicules, 'date_debut' => $dateDebut ?: $t->date_debut, 'date_fin' => $dateFin ?: $t->date_fin]);

        return new InfoDossierTransport($t, 'Votre devis de transport régulier', 'voici notre proposition : '.TransportGroupe::fcfa($prixMensuel).' par mois'
            .($t->nb_vehicules ? ' ('.$t->nb_vehicules.' véhicule'.($t->nb_vehicules > 1 ? 's' : '').')' : '').'.'.($message ? ' '.$message : '').' Acceptez-la depuis votre lien de suivi.');
    }

    /** E-mail d'annulation, sans rien enregistrer. */
    public static function emailAnnulation(TransportRegulier $t, ?string $motif): InfoDossierTransport
    {
        return new InfoDossierTransport($t, 'Demande de transport régulier annulée', 'votre demande '.$t->ref.' est annulée.'.($motif ? ' Motif : '.$motif.'.' : ''));
    }

    public function accepterDevis(TransportRegulier $t, ?User $client = null): void
    {
        $this->exigerStatut($t, [StatutTransportRegulier::DevisEnvoye]);
        $t->update(['statut' => StatutTransportRegulier::Accepte, 'accepte_at' => now()]);
        Audit::noter('regulier.devis_accepte', 'Devis accepté par le client '.$t->ref, $t, ['prix_mensuel' => (int) $t->prix_mensuel], null, $client);
        Notifier::dossierEquipe($t, 'Devis de transport régulier accepté', $t->contact_nom.' ('.$t->etablissement.') a accepté le devis '.$t->ref.'.');
        Notifier::dossier($t, 'Devis accepté, merci !', 'nous préparons votre contrat et l’organisation des trajets. Nous vous contactons pour la signature et le démarrage.');
    }

    /** Contrat signé : le service démarre. */
    public function demarrer(TransportRegulier $t, User $admin, ?string $dateDebut = null): void
    {
        $this->exigerStatut($t, [StatutTransportRegulier::DevisEnvoye, StatutTransportRegulier::Accepte]);
        if (! $t->prix_mensuel) {
            throw ValidationException::withMessages(['regulier' => 'Envoyez d’abord un devis.']);
        }
        $t->update(['statut' => StatutTransportRegulier::EnCours, 'demarre_at' => now(), 'accepte_at' => $t->accepte_at ?? now(),
            'date_debut' => $dateDebut ? Carbon::parse($dateDebut) : $t->date_debut]);
        Audit::noter('regulier.demarre', 'Contrat de transport régulier démarré '.$t->ref, $t, [], null, $admin);
        Notifier::dossier($t, 'Votre transport régulier démarre', 'votre contrat est en place '.$t->libellePeriode().'. Retrouvez les véhicules et chauffeurs affectés sur votre lien de suivi.');
    }

    /**
     * Remplace les véhicules et chauffeurs affectés (une ligne par véhicule, avec le nom du circuit).
     *
     * @param  list<array{vehicule_id:?int, conducteur_id:?int, note:?string}>  $lignes
     */
    public function affecter(TransportRegulier $t, array $lignes, User $admin): void
    {
        if ($t->statut->estFinal()) {
            throw ValidationException::withMessages(['affectations' => 'Ce contrat est '.mb_strtolower($t->statut->getLabel()).'.']);
        }
        $lignes = array_values(array_filter($lignes, fn ($l) => ! empty($l['vehicule_id']) || ! empty($l['conducteur_id'])));
        $vehicules = array_filter(array_map(fn ($l) => (int) ($l['vehicule_id'] ?? 0), $lignes));
        $chauffeurs = array_filter(array_map(fn ($l) => (int) ($l['conducteur_id'] ?? 0), $lignes));
        if (count($vehicules) !== count(array_unique($vehicules)) || count($chauffeurs) !== count(array_unique($chauffeurs))) {
            throw ValidationException::withMessages(['affectations' => 'Un même véhicule ou un même chauffeur est indiqué deux fois.']);
        }
        if ($vehicules && Vehicule::whereIn('id', $vehicules)->count() !== count($vehicules)) {
            throw ValidationException::withMessages(['affectations' => 'Véhicule introuvable.']);
        }

        DB::transaction(function () use ($t, $lignes) {
            $t->affectations()->delete();
            foreach ($lignes as $l) {
                $t->affectations()->create([
                    'vehicule_id' => ! empty($l['vehicule_id']) ? (int) $l['vehicule_id'] : null,
                    'conducteur_id' => ! empty($l['conducteur_id']) ? (int) $l['conducteur_id'] : null,
                    'note' => ! empty($l['note']) ? mb_substr(trim($l['note']), 0, 150) : null,
                ]);
            }
            $t->update(['nb_vehicules' => count($lignes) ?: $t->nb_vehicules]);
        });

        $t->load('affectations.vehicule', 'affectations.conducteur');
        Audit::noter('regulier.affectation', 'Véhicules / chauffeurs affectés '.$t->ref, $t, [
            'vehicules' => $t->affectations->map(fn ($a) => $a->vehicule?->nom)->filter()->values()->all(),
        ], null, $admin);
        if ($t->statut === StatutTransportRegulier::EnCours && $t->affectations->isNotEmpty()) {
            Notifier::dossier($t, 'Vos véhicules et chauffeurs', 'voici l’organisation de votre transport : '
                .$t->affectations->map(fn ($a) => trim(($a->note ? $a->note.' : ' : '').($a->vehicule?->nom ?? 'Véhicule').($a->conducteur ? ' avec '.$a->conducteur->name : '')))->implode(', ').'.');
        }
    }

    public function terminer(TransportRegulier $t, User $admin): void
    {
        $this->exigerStatut($t, [StatutTransportRegulier::EnCours]);
        $t->update(['statut' => StatutTransportRegulier::Termine, 'termine_at' => now()]);
        Audit::noter('regulier.termine', 'Contrat de transport régulier terminé '.$t->ref, $t, [], null, $admin);
    }

    /** Annulation par l'équipe (motif obligatoire) ou par le client depuis son lien, tant que le contrat n'a pas démarré. */
    public function annuler(TransportRegulier $t, ?User $acteur, ?string $motif = null, bool $parClient = false): void
    {
        if ($t->statut->estFinal()) {
            return;
        }
        if ($parClient && $t->statut === StatutTransportRegulier::EnCours) {
            throw ValidationException::withMessages(['regulier' => 'Votre contrat est en cours : contactez-nous pour y mettre fin.']);
        }
        $t->update(['statut' => StatutTransportRegulier::Annule, 'annule_at' => now(), 'motif_annulation' => $motif]);
        Audit::noter('regulier.annule', 'Transport régulier annulé '.$t->ref, $t, [], $motif, $acteur);
        $e = self::emailAnnulation($t, $motif);
        Notifier::dossier($t, $e->titre, $e->texte);
        if ($parClient) {
            Notifier::dossierEquipe($t, 'Transport régulier annulé par le client', $t->contact_nom.' a annulé sa demande '.$t->ref.'.');
        }
    }

    private function exigerStatut(TransportRegulier $t, array $statuts): void
    {
        if (! in_array($t->statut, $statuts, true)) {
            throw ValidationException::withMessages(['regulier' => 'Action impossible : le dossier est « '.$t->statut->getLabel().' ».']);
        }
    }
}
