<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Rappel avant le départ : « veille » (J-1) ou « depart » (H-2). */
class RappelDepart extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public string $moment) {}

    public function envelope(): Envelope
    {
        $r = $this->reservation->loadMissing(['zone', 'depart.tarifs', 'depart.evenement']);
        $arret = $r->depart?->tarifs->firstWhere('zone_id', $r->zone_id);
        $heure = $arret?->heure() ?? $r->depart?->depart_at?->format('H\hi');

        return new Envelope(subject: $this->moment === 'veille'
            ? '🚌 Demain '.$heure.' : votre point de rencontre à '.$r->zone?->nom.' · '.$r->evenement()?->titre
            : '⏰ Départ dans 2 h : rendez-vous à '.$heure.' · '.$r->zone?->nom);
    }

    public function content(): Content
    {
        $r = $this->reservation->loadMissing(['zone', 'billets', 'user', 'depart.tarifs', 'depart.evenement', 'depart.vehicule']);
        $arret = $r->depart?->tarifs->firstWhere('zone_id', $r->zone_id);
        $passage = $r->depart?->depart_at?->copy();
        if ($arret?->heure_ramassage) {
            $passage?->setTimeFromTimeString((string) $arret->heure_ramassage);
        }

        return new Content(markdown: 'mail.rappel-depart', with: [
            'r' => $r,
            'evt' => $r->evenement(),
            'arret' => $arret,
            'heure' => $passage?->format('H\hi'),
            'presence' => $passage?->copy()->subMinutes(10)->format('H\hi'),
            'carte' => 'https://www.google.com/maps/search/?api=1&query='.($arret?->lat !== null
                ? $arret->lat.','.$arret->lng
                : rawurlencode(implode(', ', array_filter([$arret?->point_rdv, $r->zone?->nom, 'Abidjan'])))),
            'moment' => $this->moment,
        ]);
    }
}
