<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Pour l'équipe : un client a répondu après une annulation levée. */
class ReponseReprise extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array{oui: int, attente: int, non: int} $bilan */
    public function __construct(public Reservation $reservation, public string $titre, public string $texte, public array $bilan) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.reponse-reprise');
    }
}
