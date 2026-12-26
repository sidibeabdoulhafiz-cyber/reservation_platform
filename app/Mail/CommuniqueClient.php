<?php

namespace App\Mail;

use App\Models\Communique;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CommuniqueClient extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Communique $communique, public User $client) {}

    public function envelope(): Envelope
    {
        // Les réponses arrivent dans la boîte de réception des messages du site.
        $reponse = Setting::get('email_reception');

        return new Envelope(subject: $this->communique->sujet, replyTo: $reponse ? [$reponse] : []);
    }

    public function content(): Content
    {
        $c = $this->communique;

        return new Content(markdown: 'mail.communique', with: [
            'c' => $c,
            'paragraphes' => preg_split('/\R{2,}/', trim((string) $c->message)) ?: [],
            'refus' => $c->general() && $this->client->getKey() ? url(URL::signedRoute('offres.refuser', ['user' => $this->client->getKey()], absolute: false)) : null,
        ]);
    }
}
