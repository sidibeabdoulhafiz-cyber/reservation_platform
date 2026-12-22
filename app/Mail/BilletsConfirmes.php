<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Support\PdfBillet;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BilletsConfirmes extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        $evt = $this->reservation->evenement();

        return new Envelope(subject: 'Vos billets pour '.($evt?->titre ?? 'votre événement').' ('.$this->reservation->ref.')');
    }

    public function content(): Content
    {
        $r = $this->reservation->loadMissing(['zone', 'billets', 'depart.evenement', 'depart.tarifs', 'typeBillet.evenement', 'user', 'billets.depart.evenement', 'billets.typeBillet.evenement']);

        return new Content(markdown: 'mail.billets-confirmes', with: [
            'r' => $r,
            'billets' => $r->billetsActifs(),
            'proches' => $r->billetsProches(),
            'evt' => $r->evenement(),
            'arret' => $r->depart?->tarifs->firstWhere('zone_id', $r->zone_id),
        ]);
    }

    /** Un fichier PDF par passager, à son nom et avec son seul QR code : facile à transférer sans mélanger les billets. */
    public function attachments(): array
    {
        $this->reservation->loadMissing(['zone', 'billets.depart.evenement', 'billets.depart.tarifs', 'billets.typeBillet.evenement']);

        return $this->reservation->billetsActifs()
            ->map(fn ($billet) => Attachment::fromData(fn () => PdfBillet::pour($billet->setRelation('reservation', $this->reservation)), $billet->nomFichier())
                ->withMime('application/pdf'))
            ->all();
    }
}
