<?php

namespace App\Livewire\Groupes;

use App\Actions\Groupes\GererVoyageGroupe;
use App\Models\VoyageGroupe;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Suivi d'un voyage de groupe par le client, avec son lien personnel (sans compte) : devis, paiement, véhicules. */
#[Layout('components.layouts.site')]
#[Title('Mon voyage de groupe')]
class Suivi extends Component
{
    #[Locked]
    public int $groupeId;

    public function mount(VoyageGroupe $voyageGroupe): void
    {
        $this->groupeId = $voyageGroupe->id;
    }

    #[Computed]
    public function groupe(): VoyageGroupe
    {
        return VoyageGroupe::with(['affectations.vehicule', 'affectations.conducteur', 'paiements' => fn ($query) => $query->latest('id')])->findOrFail($this->groupeId);
    }

    public function accepterDevis(GererVoyageGroupe $gerer): void
    {
        $gerer->accepterDevis($this->groupe, auth()->user());
        unset($this->groupe);
    }

    /** Le paiement en ligne demande un compte : sans connexion, on y revient après la connexion. */
    public function payer(GererVoyageGroupe $gerer, string $choix = 'total')
    {
        if (! auth()->check()) {
            session(['url.intended' => $this->groupe->urlSuivi()]);

            return $this->redirectRoute('login');
        }
        $paiement = $gerer->creerPaiement($this->groupe, auth()->user(), in_array($choix, ['total', 'acompte'], true) ? $choix : 'total');

        return $this->redirectRoute('reservations.show', $paiement);
    }

    public function annuler(GererVoyageGroupe $gerer): void
    {
        $gerer->annuler($this->groupe, auth()->user(), 'Annulé par le client', parClient: true);
        unset($this->groupe);
    }

    public function render()
    {
        return view('livewire.groupes.suivi')->layoutData(['noindex' => true]);
    }
}
