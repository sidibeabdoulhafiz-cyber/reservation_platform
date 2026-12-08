<?php

namespace App\Mail;

use App\Models\ReservationVip;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mail du transport privé : au client (étapes de sa réservation) ou à l'équipe (nouvelle demande). */
class InfoVip extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ReservationVip $vip, public string $titre, public string $texte, public bool $pourEquipe = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre.' ('.$this->vip->ref.')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.info-vip', with: [
            'v' => $this->vip->loadMissing(['user', 'categorie', 'evenement']),
            'titre' => $this->titre,
            'texte' => $this->texte,
            'url' => $this->pourEquipe
                ? \App\Filament\Resources\ReservationsVip\ReservationVipResource::getUrl('index', panel: 'admin')
                : route('vip.suivi', $this->vip),
            'pourEquipe' => $this->pourEquipe,
        ]);
    }
}
