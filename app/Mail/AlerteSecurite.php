<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Pour un administrateur : événement important sur son compte ou sur l'argent. */
class AlerteSecurite extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lignes */
    public function __construct(public string $titre, public array $lignes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Sécurité CotaTrans : '.$this->titre);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.alerte-securite');
    }
}
