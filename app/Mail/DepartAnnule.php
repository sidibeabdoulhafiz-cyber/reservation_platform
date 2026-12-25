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
            'lien' => strlen($wa = (string) preg_replace('/\D/', '', (string) \App\Models\Setting::get('whatsapp_numero'))) >= 8 ? 'https://wa.me/'.$wa : route('contact'),
        ]);
    }
}
