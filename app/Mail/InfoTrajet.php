<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InfoTrajet extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public string $titre, public string $texte) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre.' ('.$this->reservation->ref.')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.info-trajet', with: [
            'r' => $this->reservation->loadMissing(['user']),
            'titre' => $this->titre,
            'texte' => $this->texte,
        ]);
    }
}
