<?php

namespace App\Support;

use App\Mail\BilletsConfirmes;
use App\Mail\PaiementRecu;
use App\Mail\PaiementRefuse;
use App\Mail\RappelDepart;
use App\Mail\ReservationCreee;
use App\Models\Paiement;
use App\Models\Reservation;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoie les e-mails transactionnels (Brevo en production).
 * Un échec d'envoi ne doit jamais bloquer une réservation : on journalise et on continue.
 */
final class Notifier
{
    /** Un e-mail facultatif peut être coupé dans Réglages pour économiser le quota d'envoi. */
    public static function actif(string $cle): bool
    {
        return (string) Setting::get($cle, '1') === '1';
    }

    public static function reservationCreee(Reservation $reservation): void
    {
        Alertes::envoyer($reservation->user, 'Places réservées', ($reservation->evenement()?->surPlusieursJours() ? $reservation->titreAvecDate().'. ' : '').'Il reste à payer '.number_format((int) $reservation->montant, 0, ',', ' ').' FCFA pour recevoir vos billets'
            .($reservation->expire_at ? ', avant '.$reservation->expire_at->format('H\hi') : '').'.', route('reservations.show', $reservation), ['tag' => 'resa-'.$reservation->id]);
        if (! self::actif('mail_reservation_creee')) {
            return;
        }
        self::envoyer($reservation, new ReservationCreee($reservation));
    }

    public static function paiementRecu(Paiement $paiement): void
    {
        $r = $paiement->reservation;
        Alertes::envoyer($r?->user, 'Reçu bien arrivé', 'Nous vérifions votre paiement. Vos billets arrivent juste après.', $r ? route('reservations.show', $r) : null, ['tag' => 'resa-'.$r?->id]);
        if (! self::actif('mail_paiement_recu')) {
            return;
        }
        self::envoyer($paiement->reservation, new PaiementRecu($paiement->reservation));
    }

    public static function billetsConfirmes(Reservation $reservation): void
    {
        // Paiement de transport privé : pas de billet QR, un e-mail de confirmation du paiement.
        if ($reservation->type === \App\Enums\ReservationType::Vip && $reservation->reservationVip) {
            $vip = $reservation->reservationVip->fresh();
            $reste = $vip->resteAPayer();
            self::vip($vip, 'Paiement reçu, transport confirmé', 'nous avons reçu '.number_format((int) $reservation->montant, 0, ',', ' ').' FCFA. Votre transport privé est confirmé.'
                .($reste > 0 ? ' Reste à régler : '.number_format($reste, 0, ',', ' ').' FCFA, au plus tard '.\App\Support\TransportVip::soldeAvantHeures().' h avant le départ.' : ''));

            return;
        }

        if ($reservation->type === \App\Enums\ReservationType::Groupe && $reservation->voyageGroupe) {
            $g = $reservation->voyageGroupe->fresh();
            $reste = $g->resteAPayer();
            self::dossier($g, 'Paiement reçu, voyage confirmé', 'nous avons reçu '.number_format((int) $reservation->montant, 0, ',', ' ').' FCFA. Votre voyage de groupe est confirmé.'
                .($reste > 0 ? ' Reste à régler : '.number_format($reste, 0, ',', ' ').' FCFA avant le départ.' : ''));

            return;
        }

        self::envoyer($reservation, new BilletsConfirmes($reservation));
        self::vehiculeAPrevoir($reservation);
        Alertes::envoyer($reservation->user, '🎟️ Vos billets sont prêts', 'Paiement validé'.self::rendezVous($reservation).' Touchez pour les ouvrir.', route('reservations.show', $reservation), ['tag' => 'resa-'.$reservation->id, 'image' => $reservation->evenement()?->imageUrl(), 'bouton' => 'Ouvrir mes billets']);
    }

    /**
     * Départs peu remplis : l'équipe est prévenue (cloche, notification, un seul e-mail groupé). Les clients ne reçoivent rien.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Depart>  $departs
     */
    public static function departsADecider(\Illuminate\Support\Collection $departs): void
    {
        $n = $departs->count();
        $titre = $n > 1 ? $n.' départs peu remplis : à vous de décider' : 'Départ peu rempli : à vous de décider';
        $lignes = $departs->map(fn ($d) => $d->nom.' ('.$d->evenement?->titre.'), '.$d->depart_at->locale('fr')->translatedFormat('l j F à H\hi').' : '
            .(int) Reservation::where('depart_id', $d->id)->attendues()->sum('quantite').' place(s) réservée(s) sur '.$d->places_total)->values()->all();
        foreach (rescue(fn () => app(\App\Actions\Departs\FusionnerDeparts::class)->propositions(\App\Filament\Widgets\Remboursements::imminents()->pluck('depart'))
            ->filter(fn ($f) => $f['departs']->pluck('id')->intersect($departs->pluck('id'))->isNotEmpty()), collect()) as $f) {
            $lignes[] = 'Proposition : regrouper '.$f['departs']->map(fn ($d) => $d->nom)->implode(', ').' dans un seul car ('.$f['places'].' places sur '.$f['cible']->places_total.')';
        }
        \App\Models\User::where('role', 'admin')->where('actif', true)->get()
            ->each(fn ($u) => Alertes::envoyer($u, $titre, implode(' · ', $lignes).'. Rien n’est annulé sans vous.', url('/admin')));

        $email = Setting::get('email_reception') ?: config('mail.from.address');
        if (! $email) {
            return;
        }
        try {
            $mail = new \App\Mail\DepartsADecider($titre, $lignes);
            config('mail.en_file') ? Mail::to($email)->queue($mail) : Mail::to($email)->send($mail);
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $email, 'DepartsADecider', $e);
        }
    }

    /** Un groupe a payé mais n'a pas encore de véhicule : l'équipe est prévenue tout de suite. */
    private static function vehiculeAPrevoir(Reservation $reservation): void
    {
        $d = $reservation->renfort_at ? $reservation->depart : null;
        if (! $d) {
            return;
        }
        $titre = 'Véhicule supplémentaire à prévoir : '.$d->nom;
        $texte = $reservation->quantite.' personne(s) ont payé et n’ont pas de véhicule ('.$d->evenement?->titre.', '.$d->depart_at->locale('fr')->translatedFormat('l j F à H\hi').', réservation '.$reservation->ref.').';
        \App\Models\User::where('role', 'admin')->where('actif', true)->get()->each(fn ($u) => Alertes::envoyer($u, $titre, $texte, url('/admin')));

        $email = Setting::get('email_reception') ?: config('mail.from.address');
        if (! $email) {
            return;
        }
        try {
            $mail = new \App\Mail\VehiculeAPrevoir($titre, $texte);
            config('mail.en_file') ? Mail::to($email)->queue($mail) : Mail::to($email)->send($mail);
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $email, 'VehiculeAPrevoir', $e, $reservation->id);
        }
    }

    /** Le client paiera à la montée : il reçoit déjà ses billets, avec le montant à prévoir. */
    public static function placesReserveesJourJ(Reservation $reservation): void
    {
        self::envoyer($reservation, new BilletsConfirmes($reservation));
        Alertes::envoyer($reservation->user, 'Places réservées', 'Vos billets sont prêts. Prévoyez '.number_format((int) $reservation->montant, 0, ',', ' ').' FCFA à la montée.', route('reservations.show', $reservation), ['tag' => 'resa-'.$reservation->id]);
    }

    public static function paiementRefuse(Reservation $reservation, string $motif): void
    {
        self::envoyer($reservation, new PaiementRefuse($reservation, $motif));
        Alertes::envoyer($reservation->user, 'Reçu non validé', 'Envoyez un nouveau reçu pour confirmer vos places.', route('reservations.show', $reservation));
    }

    public static function infoTrajet(Reservation $reservation, string $titre, string $texte, array $push = []): void
    {
        self::envoyer($reservation, new \App\Mail\InfoTrajet($reservation, $titre, $texte));
        Alertes::envoyer($reservation->user, $titre, ucfirst($texte), $push['url'] ?? route('reservations.show', $reservation), $push);
    }

    /** Annulation levée : le client doit confirmer pour réactiver ses billets. */
    public static function repriseProposee(Reservation $r): void
    {
        $quand = app(\App\Actions\Departs\FusionnerDeparts::class)->rendezVous($r->depart, (int) $r->zone_id);
        self::envoyer($r, new \App\Mail\RepriseVoyage($r, $quand));
        Alertes::envoyer($r->user, 'Votre voyage est maintenu', 'L’annulation est levée. Rendez-vous '.$quand.'. Touchez pour confirmer et réactiver vos billets.', $r->lienReprise(), ['tag' => 'resa-'.$r->id]);
    }

    /** Prévient l'équipe : un client qui devait payer à la montée ne vient plus. */
    public static function annuleeParClient(Reservation $r): void
    {
        $places = $r->quantite.' place'.($r->quantite > 1 ? 's' : '');
        $texte = $r->ref.', départ '.$r->depart?->nom.' du '.$r->depart?->depart_at->format('d/m à H\hi').'. '
            .$places.($r->quantite > 1 ? ' de nouveau libres' : ' de nouveau libre').'. Il devait payer à la montée : rien à rembourser.';
        \App\Models\User::where('role', 'admin')->where('actif', true)->get()
            ->each(fn ($u) => Alertes::envoyer($u, ($r->user?->name ?? 'Un client').' a annulé son voyage', $texte, url('/admin/reservations'), ['tag' => 'annule-'.$r->id]));
    }

    /** Prévient l'équipe : un client a confirmé son voyage, ou préfère être remboursé. */
    public static function repriseReponse(Reservation $r, bool $vient): void
    {
        $nom = $r->user?->name ?? 'Un client';
        $places = $r->quantite.' place'.($r->quantite > 1 ? 's' : '');
        $titre = $vient ? $nom.' a confirmé son voyage' : $nom.' préfère être remboursé';
        $texte = $r->ref.', '.$places.', départ '.$r->depart?->nom.' du '.$r->depart?->depart_at->format('d/m à H\hi').'. '
            .($vient ? 'Ses QR codes sont valables, plus rien à rembourser.' : 'À rembourser : '.number_format((int) $r->montant, 0, ',', ' ').' FCFA.');
        \App\Models\User::where('role', 'admin')->where('actif', true)->get()
            ->each(fn ($u) => Alertes::envoyer($u, $titre, $texte, url('/admin/remboursements'), ['tag' => 'reprise-'.$r->id]));

        $email = Setting::get('email_reception') ?: config('mail.from.address');
        if (! $email) {
            return;
        }
        try {
            $mail = new \App\Mail\ReponseReprise($r, $titre, $texte, SuiviReprises::bilan());
            config('mail.en_file') ? Mail::to($email)->queue($mail) : Mail::to($email)->send($mail);
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $email, 'ReponseReprise', $e);
        }
    }

    public static function departAnnule(Reservation $reservation): void
    {
        self::envoyer($reservation, new \App\Mail\DepartAnnule($reservation));
        if ($reservation->renfort_at) {
            Alertes::envoyer($reservation->user, 'Réservation annulée', 'Aucun véhicule supplémentaire n’a pu être trouvé.'.($reservation->remboursement_a_faire ? ' Vous serez remboursé à 100 %.' : ''), route('reservations.show', $reservation));

            return;
        }
        Alertes::envoyer($reservation->user, 'Départ annulé', $reservation->remboursement_a_faire ? 'Votre départ est annulé, vous serez remboursé.' : 'Votre départ est annulé. Vous n’avez rien à payer.', route('reservations.show', $reservation));
    }

    /** « : rendez-vous samedi 26 décembre à 18h00, Siporex. » pour les notifications ; « . » si ce n'est pas un trajet en car. */
    private static function rendezVous(Reservation $r): string
    {
        $d = $r->depart;
        if (! $d) {
            return $r->evenement()?->surPlusieursJours() ? ' : '.$r->titreAvecDate().'.' : '.';
        }
        $arret = $d->tarifs->firstWhere('zone_id', $r->zone_id);

        return ' : rendez-vous '.$d->depart_at->locale('fr')->translatedFormat('l j F').' à '.($arret?->heure() ?? $d->depart_at->format('H\hi')).', '.($arret?->point_rdv ?: $r->zone?->nom).'.';
    }

    public static function rappelDepart(Reservation $reservation, string $moment): void
    {
        Alertes::envoyer($reservation->user, $moment === 'veille' ? '🚌 C’est demain !' : '⏰ Votre car passe bientôt',
            ucfirst(ltrim(self::rendezVous($reservation), ' :')).' Soyez là 10 minutes avant : le car n’attend pas.', route('trajet', ['r' => $reservation->ref]), ['image' => $reservation->evenement()?->imageUrl(), 'bouton' => 'Voir mon trajet']);
        if (! self::actif($moment === 'veille' ? 'mail_rappel_veille' : 'mail_rappel_depart')) {
            return;
        }
        self::envoyer($reservation, new RappelDepart($reservation, $moment));
    }

    /** Étape d'une réservation de transport privé : e-mail au client + alerte dans l'application. */
    public static function vip(\App\Models\ReservationVip $vip, string $titre, string $texte): void
    {
        $email = $vip->contact_email ?: $vip->user?->email;
        if ($email) {
            try {
                $envoi = Mail::to($email, $vip->contact_nom);
                config('mail.en_file') ? $envoi->queue(new \App\Mail\InfoVip($vip, $titre, $texte)) : $envoi->send(new \App\Mail\InfoVip($vip, $titre, $texte));
            } catch (Throwable $e) {
                report($e);
                JournalEmails::echec((string) $email, 'InfoVip', $e);
            }
        }
        Alertes::envoyer($vip->user, $titre, ucfirst($texte), route('vip.suivi', $vip));
    }

    /** Étape d'un voyage de groupe ou d'un contrat de transport régulier : e-mail au contact, alerte s'il a un compte. */
    public static function dossier(\App\Models\VoyageGroupe|\App\Models\TransportRegulier $dossier, string $titre, string $texte): void
    {
        if ($dossier->contact_email) {
            try {
                $envoi = Mail::to($dossier->contact_email, $dossier->contact_nom);
                $mail = new \App\Mail\InfoDossierTransport($dossier, $titre, $texte);
                config('mail.en_file') ? $envoi->queue($mail) : $envoi->send($mail);
            } catch (Throwable $e) {
                report($e);
                JournalEmails::echec((string) $dossier->contact_email, 'InfoDossierTransport', $e);
            }
        }
        if ($dossier->user) {
            Alertes::envoyer($dossier->user, $titre, ucfirst($texte), $dossier->urlSuivi());
        }
    }

    /** Nouvelle demande de voyage de groupe ou de transport régulier : prévient l'équipe. */
    public static function dossierEquipe(\App\Models\VoyageGroupe|\App\Models\TransportRegulier $dossier, string $titre, string $texte): void
    {
        $email = Setting::get('email_reception') ?: config('mail.from.address');
        if (! $email) {
            return;
        }
        try {
            $mail = new \App\Mail\InfoDossierTransport($dossier, $titre, $texte, true);
            config('mail.en_file') ? Mail::to($email)->queue($mail) : Mail::to($email)->send($mail);
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $email, 'InfoDossierTransport', $e);
        }
    }

    /** Nouvelle demande de transport privé : prévient l'équipe (adresse de réception des messages du site). */
    public static function vipEquipe(\App\Models\ReservationVip $vip): void
    {
        $email = Setting::get('email_reception') ?: config('mail.from.address');
        if (! $email) {
            return;
        }
        try {
            $mail = new \App\Mail\InfoVip($vip, 'Nouvelle demande de transport privé', $vip->contact_nom.' ('.$vip->contact_tel.') demande un transport privé : '.$vip->statut->getLabel().'.', true);
            config('mail.en_file') ? Mail::to($email)->queue($mail) : Mail::to($email)->send($mail);
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $email, 'InfoVip', $e);
        }
    }

    private static function envoyer(Reservation $reservation, Mailable $mail): void
    {
        $user = $reservation->user;

        if (! $user?->email) {
            return;
        }

        try {
            $envoi = Mail::to($user->email, $user->name);
            config('mail.en_file') ? $envoi->queue($mail) : $envoi->send($mail);
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $user->email, class_basename($mail), $e, $reservation->exists ? $reservation->id : null);
        }
    }
}
