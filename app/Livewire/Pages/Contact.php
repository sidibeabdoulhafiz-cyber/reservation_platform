<?php

namespace App\Livewire\Pages;

use App\Livewire\Pages\Concerns\EnvoieMessage;
use App\Models\Message;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.site')]
class Contact extends Component
{
    use EnvoieMessage;

    public string $nom = '';

    public string $email = '';

    public string $tel = '';

    public string $sujet = '';

    public string $message = '';

    /** Arrivé par le bouton « Répondre » d'un e-mail : une réponse courte comme « Oui » est acceptée. */
    #[Locked]
    public bool $suite = false;

    public function mount(): void
    {
        if ($u = auth()->user()) {
            $this->nom = $u->name;
            $this->email = $u->email;
            $this->tel = (string) $u->tel;
        }
        // Lien signé : personne ne peut lire les coordonnées d'un autre en changeant le numéro.
        $m = request()->has('suite') && request()->hasValidSignatureWhileIgnoring(['fbclid', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', '_se'], false)
            ? Message::find(request()->integer('suite')) : null;
        if ($m) {
            $this->suite = true;
            $this->nom = (string) $m->nom;
            $this->email = (string) $m->email;
            $this->tel = (string) $m->tel;
            $this->sujet = Str::limit('Re : '.preg_replace('/^(Re : )+/', '', $m->objet()), 140);
        }
    }

    public function envoyer(): void
    {
        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'tel' => ['nullable', 'string', 'max:30'],
            'sujet' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', $this->suite ? 'min:2' : 'min:10', 'max:3000'],
        ], [], ['nom' => 'nom', 'email' => 'e-mail', 'sujet' => 'sujet', 'message' => 'message']);

        $this->enregistrerEtNotifier([...$donnees, 'type' => 'contact']);
    }

    public function render()
    {
        return view('livewire.pages.contact')
            ->title('Nous contacter')
            ->layoutData([
                'description' => 'Une question sur une réservation, un départ ou un paiement ? Écrivez à l’équipe CotaTrans, réponse rapide.',
            ]);
    }
}
