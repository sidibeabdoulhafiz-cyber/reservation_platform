<?php

namespace App\Mail;

use App\Models\Message;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** Réponse de l'équipe CotaTrans à une demande d'organisateur ou à un message de contact. */
class ReponseMessage extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Message $m, public string $sujet, public string $texte, public bool $completer = false) {}

    public function envelope(): Envelope
    {
        $repondreA = Setting::get('email_reception') ?: config('mail.from.address');

        return new Envelope(
            subject: $this->sujet,
            replyTo: $repondreA ? [new Address($repondreA, 'CotaTrans')] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.reponse-message', with: [
            'completer' => $this->completer, 'm' => $this->m, 'texte' => $this->texte,
            // Formulaire de contact déjà rempli : la suite arrive dans le back-office, pas dans une boîte e-mail.
            'lien' => $this->completer ? \App\Support\DemandeTransport::lien($this->m) : url(URL::signedRoute('contact', ['suite' => $this->m->id], absolute: false)),
        ]);
    }
}
