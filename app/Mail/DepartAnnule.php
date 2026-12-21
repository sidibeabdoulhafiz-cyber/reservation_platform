<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DepartAnnule extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->reservation->renfort_at ? 'Réservation annulée' : 'Départ annulé').($this->reservation->remboursement_a_faire ? ' : vous serez remboursé (' : ' (').$this->reservation->ref.')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.depart-annule', with: [
            'r' => $this->reservation->loadMissing(['depart.evenement', 'user']),
            'seuil' => (int) config('cotatrans.seuil_maintien_pourcent', 50),
        ]);
    }
}
