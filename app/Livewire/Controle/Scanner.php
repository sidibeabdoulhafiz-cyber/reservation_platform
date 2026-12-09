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

    public function mount(): void
    {
        abort_unless(Auth::user()?->peutScanner(), 403);

        // S'il n'y a qu'un seul départ contrôlable en ce moment, on le choisit pour l'agent.
        if ($this->departsControlables->count() === 1) {
            $this->departId = $this->departsControlables->first()->id;
        }
    }

    /** Départs que l'on peut contrôler maintenant (12 h avant l'aller jusqu'à 24 h après le retour). */
    #[Computed]
    public function departsControlables(): Collection
    {
        return Depart::query()
            ->with(['evenement', 'vehicule'])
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
            ->orderBy('nom_passager')
            ->get(['id', 'numero', 'nom_passager', 'siege', 'aller_scanne_at', 'retour_scanne_at']);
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
            'arret' => $billet->reservation?->zone?->nom,
            'aller' => $billet->aller_scanne_at?->format('H:i'),
            'retour' => $billet->retour_scanne_at?->format('H:i'),
            'sens' => $resultat['sens'],
        ] : null;
        $this->numero = '';
    }

    public function updatedSens(): void
    {
        if (! in_array($this->sens, ScanBillet::SENS, true)) {
            $this->sens = 'aller';
        }
        $this->reset('statut', 'message', 'detail');
    }

    public function render()
    {
        return view('livewire.controle.scanner');
    }
}
