<?php

namespace App\Livewire\Reservations;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\SubmitPaymentProof;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Support\Notifier;
use App\Support\Wave;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.site')]
#[Title('Ma réservation')]
class Suivi extends Component
{
    use AuthorizesRequests, WithFileUploads;

    #[Locked]
    public int $reservationId;

    public string $transaction_id = '';

    public int|string $montant_declare = '';

    public $capture = null;

    /** Réservation « jour J » : le client veut finalement payer avant le départ. */
    public bool $payerAvant = false;

    /** Le client regarde les autres points de ramassage. */
    public bool $choixRamassage = false;

    public int|string|null $nouveauPoint = null;

    public function mount(Reservation $reservation): void
    {
        $this->authorize('view', $reservation);
        $this->reservationId = $reservation->id;
    }

    #[Computed]
    public function reservation(): Reservation
    {
        return Reservation::query()
            ->with([
                'zone',
                'depart.evenement',
                'depart.tarifs',
                'typeBillet.evenement',
                'billets.depart.evenement',
                'billets.typeBillet.evenement',
                'paiements' => fn ($q) => $q->latest('id'),
            ])
            ->findOrFail($this->reservationId);
    }

    #[Computed]
    public function etape(): string
    {
        return match ($this->reservation->statut) {
            ReservationStatus::APayer => $this->reservation->aEncaisser() && ! $this->payerAvant ? 'jourj' : 'payer',
            ReservationStatus::EnVerification => 'attendre',
            ReservationStatus::Payee => 'billets',
            default => 'close',
        };
    }

    public function lienWave(): ?string
    {
        return Wave::lien($this->reservation->montant);
    }

    /**
     * Paiement SasPay en cours : la page redemande le statut à SasPay toutes les 10 secondes (au plus une fois
     * toutes les 10 secondes par réservation, même avec plusieurs onglets). Les billets s'affichent dès que c'est payé.
     */
    public function verifierPaiementEnLigne(\App\Services\SasPay $saspay): void
    {
        $r = $this->reservation;
        $this->authorize('view', $r);
        if ($r->statut !== \App\Enums\ReservationStatus::APayer || ! $r->saspay_session_id
            || ! \Illuminate\Support\Facades\Cache::add('saspay-verif:'.$r->id, 1, 10)) {
            return;
        }
        $saspay->verifier($r);
        $this->reservation = $r->fresh();
    }

    public function payerEnLigne(\App\Services\SasPay $saspay)
    {
        $reservation = $this->reservation;
        $this->authorize('submitProof', $reservation);
        abort_unless(\App\Services\SasPay::actif(), 404);

        // Anti double clic : une seule création de page de paiement à la fois pour cette réservation.
        $verrou = \Illuminate\Support\Facades\Cache::lock('saspay-session:'.$reservation->id, 15);
        if (! $verrou->get()) {
            return null;
        }
        try {
            return redirect()->away($saspay->creerSession($reservation));
        } catch (\RuntimeException $e) {
            $this->addError('paiement_en_ligne', $e->getMessage());

            return null;
        } finally {
            $verrou->release();
        }
    }

    /** Garde les places et émet les billets : le client paiera à la montée. */
    public function choisirJourJ(\App\Actions\Reservations\ChoisirJourJ $choisir, \App\Services\SasPay $saspay): void
    {
        $reservation = $this->reservation;
        $this->authorize('submitProof', $reservation);
        // Un paiement en ligne vient peut-être de réussir : dans ce cas la réservation est déjà payée.
        if ($reservation->saspay_session_id) {
            rescue(fn () => $saspay->verifier($reservation), report: false);
        }
        if ($reservation->fresh()->statut === ReservationStatus::APayer) {
            Notifier::placesReserveesJourJ($choisir->handle($reservation, auth()->user()));
        }
        unset($this->reservation, $this->etape);
    }

    public function payerAvantLeDepart(): void
    {
        $this->payerAvant = true;
        unset($this->etape);
    }

    public function submitProof(SubmitPaymentProof $submit): void
    {
        $reservation = $this->reservation;
        $this->authorize('submitProof', $reservation);

        $this->transaction_id = strtoupper(preg_replace('/\s+/', '', $this->transaction_id) ?? '');

        $data = $this->validate([
            'capture' => ['required', 'image', 'max:4096'],
            'transaction_id' => ['required', 'string', 'min:6', 'max:40'],
            'montant_declare' => ['required', 'integer', 'min:1'],
        ], [
            'capture.required' => 'Ajoutez la capture d’écran du reçu Wave.',
            'capture.image' => 'Le fichier doit être une image (capture d’écran).',
            'capture.max' => 'L’image ne doit pas dépasser 4 Mo.',
            'transaction_id.required' => 'Recopie l’identifiant de transaction affiché sur le reçu.',
            'transaction_id.min' => 'L’identifiant de transaction semble trop court.',
            'montant_declare.required' => 'Indiquez le montant payé.',
            'montant_declare.integer' => 'Le montant doit être un nombre entier en FCFA.',
        ]);

        $paiement = $submit->handle($reservation, (int) $data['montant_declare'], $data['transaction_id'], $data['capture']);

        Notifier::paiementRecu($paiement);

        $this->reset('capture', 'transaction_id');
        unset($this->reservation, $this->etape);
    }

    /** Range (ou remet) la partie « Billets de vos proches ». Rien n'est supprimé : les billets restent valables. */
    public function basculerProches(): void
    {
        $r = $this->reservation;
        $this->authorize('view', $r);
        $r->forceFill(['proches_masques_at' => $r->proches_masques_at ? null : now()])->save();
        unset($this->reservation);
    }

    /** Demande un autre point de ramassage : rien ne change avant la validation de l'équipe. */
    public function demanderRamassage(\App\Actions\Reservations\ChangerArret $changer): void
    {
        $this->resetErrorBag();
        $changer->demander($this->reservation, (int) $this->nouveauPoint, auth()->user());
        $this->reset('choixRamassage', 'nouveauPoint');
        unset($this->reservation);
    }

    public function retirerDemandeRamassage(\App\Actions\Reservations\ChangerArret $changer): void
    {
        $changer->retirer($this->reservation, auth()->user());
        unset($this->reservation);
    }

    public function annuler(CancelReservation $cancel): void
    {
        $reservation = $this->reservation;
        $this->authorize('submitProof', $reservation);
        try {
            $cancel->handle($reservation, auth()->user());
        } finally {
            unset($this->reservation, $this->etape);
        }
    }

    public function render()
    {
        return view('livewire.reservations.suivi');
    }
}
