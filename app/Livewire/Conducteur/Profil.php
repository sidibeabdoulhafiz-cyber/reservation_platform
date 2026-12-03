<?php

namespace App\Livewire\Conducteur;

use App\Models\Depart;
use App\Models\Vehicule;
use App\Support\Audit;
use App\Support\ImagePropre;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Le chauffeur renseigne lui-même son profil (nom, téléphone, photo) et son véhicule (nom, marque, couleur,
 * immatriculation, places, confort). Les passagers de ses trajets voient ces informations dans « Mon trajet ».
 * Il ne peut modifier que SON véhicule (jamais celui d'un autre chauffeur) ; chaque modification est journalisée.
 */
#[Layout('components.layouts.site')]
#[Title('Mon profil et mon véhicule')]
class Profil extends Component
{
    use WithFileUploads;

    public const COULEURS = [
        '#F4F4F4' => 'Blanc', '#1C1C1C' => 'Noir', '#8A8F98' => 'Gris', '#C0C4CA' => 'Argent',
        '#C62828' => 'Rouge', '#FB7212' => 'Orange', '#F2C200' => 'Jaune', '#2E7D32' => 'Vert',
        '#1E5BC6' => 'Bleu', '#0E2A47' => 'Bleu marine', '#6D4C2F' => 'Marron', '#D8C7A0' => 'Beige',
    ];

    public string $nom = '';

    public string $tel = '';

    public $photo = null;

    public ?int $vehiculeId = null;

    public string $vNom = '';

    public string $vMarque = '';

    public string $vCouleur = '#F4F4F4';

    public string $vPlaque = '';

    public int|string $vPlaces = 18;

    public string $vDescription = '';

    public bool $enregistre = false;

    public function mount(): void
    {
        $u = Auth::user();
        abort_unless($u?->estConducteur(), 403);
        $this->nom = (string) $u->name;
        $this->tel = (string) $u->tel;

        $v = $this->vehiculeModifiable();
        if ($v) {
            $this->vehiculeId = $v->id;
            $this->vNom = (string) $v->nom;
            $this->vMarque = (string) $v->marque_modele;
            $this->vCouleur = $v->couleurSure();
            $this->vPlaque = (string) $v->immatriculation;
            $this->vPlaces = (int) $v->capacite;
            $this->vDescription = (string) $v->description;
        }
    }

    /** Son véhicule : celui qui lui est attribué, sinon celui de son prochain trajet s'il n'appartient à aucun autre chauffeur. */
    private function vehiculeModifiable(): ?Vehicule
    {
        $id = Auth::id();
        $v = Vehicule::where('conducteur_id', $id)->first();
        if ($v) {
            return $v;
        }
        $v = Depart::where('conducteur_id', $id)->whereNotNull('vehicule_id')->where('depart_at', '>=', now()->subDay())
            ->orderBy('depart_at')->first()?->vehicule;

        return $v && ($v->conducteur_id === null || $v->conducteur_id === $id) ? $v : null;
    }

    public function choisirCouleur(string $hex): void
    {
        if (array_key_exists($hex, self::COULEURS) || preg_match('/^#[0-9A-Fa-f]{6}$/', $hex)) {
            $this->vCouleur = strtoupper($hex);
        }
    }

    public function enregistrer(): void
    {
        $u = Auth::user();
        abort_unless($u?->estConducteur(), 403);
        $this->vPlaque = strtoupper(trim(preg_replace('/\s+/', ' ', $this->vPlaque)));
        $vehicule = $this->vehiculeId ? Vehicule::find($this->vehiculeId) : null;
        // Sécurité : jamais le véhicule d'un autre chauffeur, même si l'identifiant a été modifié dans la page.
        abort_if($vehicule && $vehicule->conducteur_id !== null && $vehicule->conducteur_id !== $u->id, 403);
        abort_if($vehicule && ! $this->vehiculeModifiable()?->is($vehicule), 403);

        $data = $this->validate([
            'nom' => ['required', 'string', 'min:3', 'max:80'],
            'tel' => ['required', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'photo' => ['nullable', 'image', 'max:4096'],
            'vNom' => ['required', 'string', 'max:60'],
            'vMarque' => ['nullable', 'string', 'max:80'],
            'vCouleur' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'vPlaque' => ['required', 'string', 'max:20', Rule::unique('vehicules', 'immatriculation')->ignore($vehicule?->id)],
            'vPlaces' => ['required', 'integer', 'min:1', 'max:80'],
            'vDescription' => ['nullable', 'string', 'max:300'],
        ], [
            'tel.regex' => 'Numéro invalide (chiffres uniquement, ex. 07 00 00 00 00).',
            'vPlaque.unique' => 'Cette immatriculation est déjà enregistrée pour un autre véhicule.',
            'vNom.required' => 'Donnez un nom au véhicule (ex. Sprinter 1).',
            'vPlaque.required' => 'L’immatriculation aide les passagers à reconnaître le car.',
        ]);

        DB::transaction(function () use ($u, $data, &$vehicule) {
            $avant = $vehicule?->only(['nom', 'marque_modele', 'couleur', 'immatriculation', 'capacite', 'description']);
            $u->update([
                'name' => $data['nom'],
                'tel' => trim($data['tel']),
                ...($this->photo ? ['photo_path' => ImagePropre::stocker($this->photo, 'conducteurs', 'public', 'photo')] : []),
            ]);

            $champs = [
                'nom' => $data['vNom'], 'marque_modele' => $data['vMarque'] ?: null, 'couleur' => strtoupper($data['vCouleur']),
                'immatriculation' => $data['vPlaque'], 'capacite' => (int) $data['vPlaces'], 'description' => $data['vDescription'] ?: null,
                'conducteur_id' => $u->id,
            ];
            if ($vehicule) {
                $vehicule->update($champs);
            } else {
                $vehicule = Vehicule::create([...$champs, 'actif' => true]);
                // Ses prochains trajets sans véhicule reçoivent celui-ci.
                Depart::where('conducteur_id', $u->id)->whereNull('vehicule_id')->where('depart_at', '>', now())->update(['vehicule_id' => $vehicule->id]);
            }
            Audit::noter('conducteur.profil_modifie', 'Le chauffeur a mis à jour son profil et son véhicule', $vehicule, [
                'avant' => $avant, 'apres' => $vehicule->only(['nom', 'marque_modele', 'couleur', 'immatriculation', 'capacite', 'description']),
            ]);
        });

        $this->vehiculeId = $vehicule->id;
        $this->photo = null;
        $this->enregistre = true;
    }

    public function render()
    {
        return view('livewire.conducteur.profil', [
            'couleurs' => self::COULEURS,
            'photoUrl' => Auth::user()->photoUrl(),
            'nbTrajets' => Depart::where('conducteur_id', Auth::id())->where('depart_at', '>', now())->count(),
        ]);
    }
}
