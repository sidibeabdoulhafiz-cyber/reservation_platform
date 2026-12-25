<?php

namespace App\Livewire\Controle;

use App\Actions\Reservations\ScanBillet;
use App\Models\Billet;
use App\Models\Depart;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.site')]
#[Title('Contrôle à l’entrée')]
class Scanner extends Component
{
    public string $numero = '';

    /** Sens du contrôle : « aller » (vers l'événement) ou « retour ». */
    public string $sens = 'aller';

    /** Départ (véhicule et date) que l'agent contrôle. Obligatoire pour valider un billet de transport. */
    public int|string $departId = 0;

    public ?string $statut = null;

    public ?string $message = null;

    public ?array $detail = null;

    /** Réservation à encaisser avant la montée (paiement le jour J) : référence, montant et billet présenté. */
    #[\Livewire\Attributes\Locked]
    public ?array $aEncaisser = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->peutScanner(), 403);

        // S'il n'y a qu'un seul départ contrôlable en ce moment, on le choisit pour l'agent.
        // Sinon, celui demandé depuis « Mes passagers », ou le seul qui lui est confié.
        $siens = $this->departsControlables->filter(fn (Depart $d) => in_array((int) Auth::id(), $d->idsControleurs(), true));
        $this->departId = $this->departsControlables->firstWhere('id', request()->integer('depart'))?->id
            ?? match (true) {
                $this->departsControlables->count() === 1 => $this->departsControlables->first()->id,
                $siens->count() === 1 => $siens->first()->id,
                default => 0,
            };
    }

    /** Départs que l'on peut contrôler maintenant (12 h avant l'aller jusqu'à 24 h après le retour). */
    #[Computed]
    public function departsControlables(): Collection
    {
        return Depart::query()
            ->with(['evenement', 'vehicule', 'tarifs.zone'])
            ->where('depart_at', '<=', now()->addHours(12))
            ->whereRaw('coalesce(retour_at, depart_at) >= ?', [now()->subHours(24)])
            ->orderBy('depart_at')
            ->get()
            ->filter(fn (Depart $d) => ScanBillet::fenetreOuverte($d))
            ->values();
    }

    /** Passagers du départ choisi : à bord ou attendus. */
    #[Computed]
    public function passagers(): Collection
    {
        if (! (int) $this->departId) {
            return collect();
        }

        return Billet::query()
            ->where('depart_id', (int) $this->departId)
            ->where('statut', '!=', \App\Enums\BilletStatus::Annule->value)
            ->whereHas('reservation', fn ($q) => $q->dansLeVehicule())
            ->with(['reservation:id,statut,jour_j_at,zone_id', 'reservation.zone:id,nom'])
            ->orderBy('nom_passager')
            ->get(['id', 'reservation_id', 'numero', 'nom_passager', 'siege', 'aller_scanne_at', 'retour_scanne_at']);
    }

    public function verifier(ScanBillet $scan): void
    {
        $this->validate([
            'numero' => ['required', 'string', 'min:8', 'max:20'],
        ], [
            'numero.required' => 'Scannez ou saisissez le numéro du billet.',
        ]);

        // Sans départ choisi, un billet d'entrée peut quand même être contrôlé ; un billet de transport est refusé (voir ScanBillet).
        $depart = (int) $this->departId ?: null;

        $resultat = $scan->handle($this->numero, Auth::user(), $this->sens, $depart);
        unset($this->passagers);

        $this->statut = $resultat['statut'];
        $this->message = $resultat['message'];
        $billet = $resultat['billet'];
        $this->detail = $billet ? [
            'numero' => $billet->numero,
            'siege' => $billet->siege,
            'passager' => $billet->nom_passager,
            'evenement' => $billet->depart?->evenement?->titre ?? $billet->typeBillet?->evenement?->titre,
            'jour' => $billet->depart ? \App\Models\Evenement::libelleJour($billet->depart->depart_at) : $billet->typeBillet?->libelleValidite(),
            'arret' => $billet->depart?->ramassage((int) $billet->reservation?->zone_id, $billet->reservation?->zone?->nom) ?: null,
            'aller' => $billet->aller_scanne_at?->format('H:i'),
            'retour' => $billet->retour_scanne_at?->format('H:i'),
            'sens' => $resultat['sens'],
        ] : null;
        $this->aEncaisser = $resultat['statut'] === 'a_encaisser' ? [
            'ref' => $billet->reservation->ref,
            'numero' => $billet->numero,
            'montant' => (int) $billet->reservation->montant,
            'places' => (int) $billet->reservation->quantite,
            'client' => $billet->reservation->user?->name,
        ] : null;
        $this->numero = '';
    }

    /** L'agent a reçu l'argent : la réservation est payée, puis le billet présenté est contrôlé. */
    public function encaisser(string $moyen, \App\Actions\Reservations\EncaisserJourJ $encaisser, ScanBillet $scan): void
    {
        if (! $this->aEncaisser) {
            return;
        }
        $attente = $this->aEncaisser;
        try {
            $encaisser->handle(\App\Models\Reservation::where('ref', $attente['ref'])->firstOrFail(), Auth::user(), $moyen);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('encaisser', collect($e->errors())->flatten()->first());
        }
        $this->numero = $attente['numero'];
        $this->verifier($scan);
    }

    public function updatedSens(): void
    {
        if (! in_array($this->sens, ScanBillet::SENS, true)) {
            $this->sens = 'aller';
        }
        $this->reset('statut', 'message', 'detail', 'aEncaisser');
    }

    public function render()
    {
        return view('livewire.controle.scanner');
    }
}
