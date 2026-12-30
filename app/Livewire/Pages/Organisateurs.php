<?php

namespace App\Livewire\Pages;

use App\Livewire\Pages\Concerns\DecritTrajet;
use App\Livewire\Pages\Concerns\EnvoieMessage;
use App\Support\DemandeTransport;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.site')]
class Organisateurs extends Component
{
    use DecritTrajet;
    use EnvoieMessage;

    public string $nom = '';

    public string $organisation = '';

    public string $email = '';

    public string $tel = '';

    public string $message = '';

    public function envoyer(): void
    {
        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'tel' => ['required', 'string', 'max:30', 'regex:/^[\d\s+().-]{8,30}$/'],
            ...$this->reglesTrajet(),
            'message' => ['nullable', 'string', 'max:3000'],
        ], [
            'tel.regex' => 'Numéro de téléphone invalide.',
            ...$this->messagesTrajet(),
        ], [
            'nom' => 'nom', 'email' => 'e-mail', 'tel' => 'téléphone',
        ]);

        $this->enregistrerEtNotifier([
            ...collect($donnees)->only(['nom', 'organisation', 'email', 'tel', 'message'])->all(),
            ...$this->valeursTrajet($donnees),
            'type' => 'organisateur',
        ]);

        if ($this->envoye && $this->site_web === '') {
            $this->dispatch('ct-conversion', type: 'devis');
        }
    }

    public function render()
    {
        return view('livewire.pages.organisateurs', ['types' => DemandeTransport::TYPES])
            ->title('Demander un devis de transport pour votre événement')
            ->layoutData([
                'description' => 'Organisateur de concert, festival, match ou sortie ? Confiez le transport aller-retour de votre public à CotaTrans. Demandez un devis gratuit en 2 minutes : vos participants arrivent à l’heure, votre public est plus nombreux.',
            ]);
    }
}
