<?php

namespace App\Livewire\Vip;

use App\Actions\Vip\GererReservationVip;
use App\Models\CategorieVip;
use App\Models\Evenement;
use App\Support\TransportVip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Demande de transport privé : un véhicule entier pour soi et ses proches, tarif affiché dès qu'il est connu. */
#[Layout('components.layouts.site')]
#[Title('Transport privé')]
class Demande extends Component
{
    #[Url(as: 'evenement', except: '')]
    public string $evenementSlug = '';

    #[Locked]
    public ?int $evenement_id = null;

    public int|string $categorie_vip_id = 0;

    public string $commune_depart = '';

    public string $adresse_depart = '';

    public string $destination = '';

    public string $jour = '';

    public string $heure = '';

    public bool $aller_retour = true;

    public string $retour_jour = '';

    public string $retour_heure = '';

    public int|string $heures_dispo = '';

    public int $nb_personnes = 2;

    public string $besoins = '';

    public string $contact_nom = '';

    public string $contact_tel = '';

    public string $contact_email = '';

    public function mount(): void
    {
        abort_unless(TransportVip::actif(), 404);

        $brouillon = session('vip_draft');
        if (is_array($brouillon)) {
            foreach ($brouillon as $k => $v) {
                if (property_exists($this, $k) && $k !== 'evenement_id') {
                    $this->{$k} = $v;
                }
            }
        }

        // Événement d'origine : public, ou privé si ce visiteur a ouvert son lien.
        $evt = $this->evenementSlug !== '' ? Evenement::where('slug', $this->evenementSlug)->where('statut', 'publie')->first() : null;
        if ($evt && $evt->accesAccorde()) {
            $this->evenement_id = $evt->id;
            $this->destination = $this->destination ?: $evt->lieu.', '.$evt->ville;
            $this->jour = $this->jour ?: $evt->debut_at->copy()->subHours(2)->format('Y-m-d');
            $this->heure = $this->heure ?: $evt->debut_at->copy()->subHours(2)->format('H:i');
            $fin = $evt->fin_at ?? $evt->debut_at->copy()->addHours(4);
            $this->retour_jour = $this->retour_jour ?: $fin->format('Y-m-d');
            $this->retour_heure = $this->retour_heure ?: $fin->format('H:i');
        } else {
            $this->evenementSlug = '';
        }

        if ($u = Auth::user()) {
            $this->contact_nom = $this->contact_nom ?: (string) $u->name;
            $this->contact_tel = $this->contact_tel ?: (string) $u->tel;
            $this->contact_email = $this->contact_email ?: (string) $u->email;
        }
        if (! $this->categorie_vip_id && ($premiere = $this->categories->first(fn ($c) => $c->places_max >= $this->nb_personnes) ?? $this->categories->first())) {
            $this->categorie_vip_id = $premiere->id;
        }
    }

    #[Computed]
    public function evenement(): ?Evenement
    {
        return $this->evenement_id ? Evenement::find($this->evenement_id) : null;
    }

    #[Computed]
    public function categories(): Collection
    {
        return CategorieVip::query()->actives()->with('tarifs')->get();
    }

    #[Computed]
    public function categorie(): ?CategorieVip
    {
        return $this->categories->firstWhere('id', (int) $this->categorie_vip_id);
    }

    #[Computed]
    public function communes(): array
    {
        return \App\Models\Promotion::communesConnues();
    }

    public function choisirCategorie(int $id): void
    {
        if ($this->categories->contains('id', $id)) {
            $this->categorie_vip_id = $id;
        }
    }

    /** Tarif affiché tout de suite, ou null (sur devis / à confirmer). Recalculé par le serveur à l'envoi. */
    #[Computed]
    public function prix(): ?int
    {
        if (! $this->categorie || trim($this->commune_depart) === '') {
            return null;
        }

        return TransportVip::tarif($this->categorie, $this->commune_depart, $this->evenement, $this->aller_retour, $this->heures_dispo !== '' ? (int) $this->heures_dispo : null);
    }

    public function envoyer(GererReservationVip $gerer)
    {
        $this->contact_tel = preg_replace('/[^\d+]/', '', $this->contact_tel) ?? '';
        $this->validate([
            'categorie_vip_id' => ['required', 'integer', 'min:1'],
            'commune_depart' => ['required', 'string', 'max:80'],
            'adresse_depart' => ['nullable', 'string', 'max:200'],
            'destination' => ['required', 'string', 'max:200'],
            'jour' => ['required', 'date_format:Y-m-d'],
            'heure' => ['required', 'date_format:H:i'],
            'retour_jour' => ['nullable', 'required_if:aller_retour,true', 'date_format:Y-m-d'],
            'retour_heure' => ['nullable', 'required_if:aller_retour,true', 'date_format:H:i'],
            'heures_dispo' => ['nullable', 'integer', 'min:1', 'max:24'],
            'nb_personnes' => ['required', 'integer', 'min:1', 'max:60'],
            'besoins' => ['nullable', 'string', 'max:1000'],
            'contact_nom' => ['required', 'string', 'max:120'],
            'contact_tel' => ['required', 'regex:/^\+?\d{8,15}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ], [
            'categorie_vip_id.min' => 'Choisissez un type de véhicule.',
            'commune_depart.required' => 'Indiquez la commune de départ.',
            'destination.required' => 'Indiquez la destination.',
            'jour.required' => 'Indiquez la date du déplacement.',
            'heure.required' => 'Indiquez l’heure de départ.',
            'retour_jour.required_if' => 'Indiquez la date du retour.',
            'retour_heure.required_if' => 'Indiquez l’heure du retour.',
            'contact_nom.required' => 'Indiquez votre nom.',
            'contact_tel.required' => 'Indiquez un numéro joignable.',
            'contact_tel.regex' => 'Numéro invalide. Exemple : 0700000000 ou +2250700000000.',
        ]);

        $donnees = [
            'categorie_vip_id' => (int) $this->categorie_vip_id,
            'evenement_id' => $this->evenement_id,
            'commune_depart' => $this->commune_depart,
            'adresse_depart' => $this->adresse_depart ?: null,
            'destination' => $this->destination,
            'depart_at' => Carbon::createFromFormat('Y-m-d H:i', $this->jour.' '.$this->heure)->toDateTimeString(),
            'aller_retour' => $this->aller_retour,
            'retour_at' => $this->aller_retour && $this->retour_jour && $this->retour_heure
                ? Carbon::createFromFormat('Y-m-d H:i', $this->retour_jour.' '.$this->retour_heure)->toDateTimeString() : null,
            'heures_dispo' => $this->heures_dispo !== '' ? (int) $this->heures_dispo : null,
            'nb_personnes' => $this->nb_personnes,
            'besoins' => trim(strip_tags($this->besoins)) ?: null,
            'contact_nom' => trim(strip_tags($this->contact_nom)),
            'contact_tel' => $this->contact_tel,
            'contact_email' => $this->contact_email ?: null,
        ];

        // Pas encore de compte : on garde la demande et on revient ici après la connexion ou l'inscription.
        if (! Auth::check()) {
            session(['vip_draft' => collect(get_object_vars($this))->only([
                'categorie_vip_id', 'commune_depart', 'adresse_depart', 'destination', 'jour', 'heure', 'aller_retour',
                'retour_jour', 'retour_heure', 'heures_dispo', 'nb_personnes', 'besoins', 'contact_nom', 'contact_tel', 'contact_email',
            ])->all()]);
            session(['url.intended' => route('vip.demande', array_filter(['evenement' => $this->evenementSlug]))]);

            return $this->redirectRoute('register');
        }

        $vip = $gerer->demander(Auth::user(), $donnees);
        session()->forget('vip_draft');

        return $this->redirectRoute('vip.suivi', $vip);
    }

    public function render()
    {
        return view('livewire.vip.demande')->layoutData([
            'description' => 'Transport privé CotaTrans : un véhicule avec chauffeur rien que pour vous, votre famille ou votre groupe, pour vos événements à Abidjan.',
        ]);
    }
}
