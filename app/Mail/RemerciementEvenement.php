<?php

namespace App\Mail;

use App\Models\Avis;
use App\Models\Campagne;
use App\Models\Evenement;
use App\Models\User;
use App\Support\Services;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class RemerciementEvenement extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Campagne $campagne, public User $client) {}

    public function envelope(): Envelope
    {
        // Les réponses arrivent dans la boîte de réception des messages du site.
        $reponse = \App\Models\Setting::get('email_reception');

        return new Envelope(subject: $this->campagne->sujet, replyTo: $reponse ? [$reponse] : []);
    }

    public function content(): Content
    {
        $c = $this->campagne;

        return new Content(markdown: 'mail.remerciement-evenement', with: [
            'paragraphes' => preg_split('/\R{2,}/', trim((string) $c->message)) ?: [],
            'services' => array_intersect_key(Services::tous(), array_flip((array) $c->services)),
            'prochains' => $c->evenements_a_venir
                ? Evenement::visibles()->where('debut_at', '>', now())->whereKeyNot($c->evenement_id)
                    ->whereHas('departs', fn ($q) => $q->ouverts()->where('depart_at', '>', now()))->orderBy('debut_at')->limit(3)->get()
                : collect(),
            'avis' => $c->evenement ? Avis::lien($this->client, $c->evenement) : null,
            'whatsapp' => Services::whatsapp(),
            'refus' => url(URL::signedRoute('offres.refuser', ['user' => $this->client->getKey()], absolute: false)),
        ]);
    }
}
