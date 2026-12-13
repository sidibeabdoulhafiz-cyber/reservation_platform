<?php

namespace App\Livewire\Regulier;

use App\Actions\Groupes\GererTransportRegulier;
use App\Models\TransportRegulier;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Suivi d'une demande de transport régulier par l'établissement, avec son lien personnel (sans compte). */
#[Layout('components.layouts.site')]
#[Title('Mon transport régulier')]
class Suivi extends Component
{
    #[Locked]
    public int $dossierId;

    public function mount(TransportRegulier $transportRegulier): void
    {
        $this->dossierId = $transportRegulier->id;
    }

    #[Computed]
    public function dossier(): TransportRegulier
    {
        return TransportRegulier::with(['affectations.vehicule', 'affectations.conducteur'])->findOrFail($this->dossierId);
    }

    public function accepterDevis(GererTransportRegulier $gerer): void
    {
        $gerer->accepterDevis($this->dossier, auth()->user());
        unset($this->dossier);
    }

    public function annuler(GererTransportRegulier $gerer): void
    {
        $gerer->annuler($this->dossier, auth()->user(), 'Annulé par le client', parClient: true);
        unset($this->dossier);
    }

    public function render()
    {
        return view('livewire.regulier.suivi')->layoutData(['noindex' => true]);
    }
}
