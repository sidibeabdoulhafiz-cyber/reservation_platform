<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Pour l'équipe : un groupe a payé et attend un véhicule supplémentaire. */
class VehiculeAPrevoir extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $titre, public string $texte) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.vehicule-a-prevoir');
    }
}
