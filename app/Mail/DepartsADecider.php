<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Pour l'équipe : des départs sont peu remplis, à maintenir ou à annuler à la main. */
class DepartsADecider extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lignes */
    public function __construct(public string $titre, public array $lignes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.departs-a-decider');
    }
}
