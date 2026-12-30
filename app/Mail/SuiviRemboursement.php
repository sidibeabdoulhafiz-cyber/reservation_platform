<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Support\EnvoiRemboursements;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/** « Avez-vous été remboursé ? », ou la preuve du virement quand le client dit n'avoir rien reçu. Il répond avec un lien signé. */
class SuiviRemboursement extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public bool $preuve = false, private ?string $autreTexte = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->preuve ? 'Preuve de votre remboursement' : ($this->reservation->peutAvoirContinue() ? 'Remboursé, ou avez-vous continué avec nous ?' : 'Avez-vous été remboursé ?')).' ('.$this->reservation->ref.')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.suivi-remboursement', with: [
            'r' => $this->reservation->loadMissing(['user', 'depart.evenement', 'typeBillet.evenement']),
            'texte' => $this->autreTexte ?? EnvoiRemboursements::texte(), 'capture' => $this->capture(),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return $this->capture() ? [Attachment::fromStorageDisk('local', $this->reservation->rembourse_preuve)->as('preuve-remboursement-'.$this->reservation->ref.'.jpg')] : [];
    }

    private function capture(): bool
    {
        return $this->preuve && $this->reservation->rembourse_preuve && Storage::disk('local')->exists($this->reservation->rembourse_preuve);
    }
}
