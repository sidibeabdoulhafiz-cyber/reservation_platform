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
        if (! self::actif('mail_reservation_creee')) {
            return;
        }
        self::envoyer($reservation, new ReservationCreee($reservation));
    }

    public static function paiementRecu(Paiement $paiement): void
    {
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
        Alertes::envoyer($reservation->user, 'Billets confirmés', 'Votre paiement est validé, vos billets sont prêts.', route('reservations.show', $reservation));
    }

    /** Le client paiera à la montée : il reçoit déjà ses billets, avec le montant à prévoir. */
    public static function placesReserveesJourJ(Reservation $reservation): void
    {
        self::envoyer($reservation, new BilletsConfirmes($reservation));
        Alertes::envoyer($reservation->user, 'Places réservées', 'Vos billets sont prêts. Prévoyez '.number_format((int) $reservation->montant, 0, ',', ' ').' FCFA à la montée.', route('reservations.show', $reservation));
    }

    public static function paiementRefuse(Reservation $reservation, string $motif): void
    {
        self::envoyer($reservation, new PaiementRefuse($reservation, $motif));
        Alertes::envoyer($reservation->user, 'Reçu non validé', 'Envoyez un nouveau reçu pour confirmer vos places.', route('reservations.show', $reservation));
    }

    public static function infoTrajet(Reservation $reservation, string $titre, string $texte): void
    {
        self::envoyer($reservation, new \App\Mail\InfoTrajet($reservation, $titre, $texte));
        Alertes::envoyer($reservation->user, $titre, ucfirst($texte), route('reservations.show', $reservation));
    }

    public static function departAnnule(Reservation $reservation): void
    {
        self::envoyer($reservation, new \App\Mail\DepartAnnule($reservation));
        Alertes::envoyer($reservation->user, 'Départ annulé', $reservation->remboursement_a_faire ? 'Votre départ est annulé, vous serez remboursé.' : 'Votre départ est annulé. Vous n’avez rien à payer.', route('reservations.show', $reservation));
    }

    public static function rappelDepart(Reservation $reservation, string $moment): void
    {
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
