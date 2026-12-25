<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** L'annulation est levée : le client confirme qu'il vient, et ses billets QR sont réactivés. */
class RepriseVoyage extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public string $rendezVous) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Votre voyage est maintenu : confirmez votre place ('.$this->reservation->ref.')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.reprise-voyage', with: ['r' => $this->reservation->loadMissing(['user', 'depart.evenement'])]);
    }
}
