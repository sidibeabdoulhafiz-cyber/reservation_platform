<?php

namespace App\Livewire\Regulier;

use App\Actions\Groupes\GererTransportRegulier;
use App\Support\Seo;
use App\Support\TransportGroupe;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pages publiques « Transport scolaire » (/transport-scolaire) et « Transport du personnel » (/transport-du-personnel) :
 * présentation indexable + demande de devis de ramassage régulier à Abidjan, sans compte obligatoire.
 */
#[Layout('components.layouts.site')]
class Demande extends Component
{
    /** scolaire | personnel : décide des textes de la page (le formulaire est le même). */
    #[Locked]
    public string $offre = 'scolaire';

    public string $type_client = 'ecole';

    public string $etablissement = '';

    public string $commune_etablissement = '';

    public string $adresse_etablissement = '';

    /** @var list<string> */
    public array $zones = [];

    public string $autres_zones = '';

    public int|string $effectif = '';

    /** @var list<string> */
    public array $jours = ['lun', 'mar', 'mer', 'jeu', 'ven'];

    public string $service = 'matin_soir';

    public string $heure_arrivee = '07:30';

    public string $heure_depart = '17:00';

    public string $date_debut = '';

    public string $date_fin = '';

    public string $besoins = '';

    public string $contact_nom = '';

    public string $contact_fonction = '';

    public string $contact_tel = '';

    public string $contact_email = '';

    /** Champ piège anti-robots : doit rester vide. */
    public string $site_web = '';

    public function mount(): void
    {
        $this->offre = request()->routeIs('regulier.personnel') ? 'personnel' : 'scolaire';
        $this->type_client = $this->offre === 'personnel' ? 'entreprise' : 'ecole';
        if ($this->offre === 'scolaire' && request()->query('pour') === 'universite') {
            $this->type_client = 'universite';
        }
        if ($this->offre === 'personnel') {
            $this->heure_arrivee = '07:45';
            $this->heure_depart = '17:30';
        }
        if ($u = Auth::user()) {
            $this->contact_nom = (string) $u->name;
            $this->contact_tel = (string) $u->tel;
            $this->contact_email = (string) $u->email;
        }
    }

    public function envoyer(GererTransportRegulier $gerer)
    {
        if ($this->site_web !== '') {
            return $this->redirectRoute($this->offre === 'personnel' ? 'regulier.personnel' : 'regulier.scolaire');   // robot : rien n'est enregistré
        }
        $this->contact_tel = preg_replace('/[^\d+]/', '', $this->contact_tel) ?? '';
        $zones = array_merge($this->zones, preg_split('/[,;\n]+/', $this->autres_zones) ?: []);
        $this->validate([
            'type_client' => ['required', 'in:'.implode(',', array_keys(TransportGroupe::TYPES_CLIENT))],
            'etablissement' => ['required', 'string', 'max:150'],
            'commune_etablissement' => ['required', 'string', 'max:80'],
            'adresse_etablissement' => ['nullable', 'string', 'max:200'],
            'zones' => ['array', 'max:20'],
            'zones.*' => ['string', 'max:60'],
            'autres_zones' => ['nullable', 'string', 'max:500'],
            'effectif' => ['required', 'integer', 'min:5', 'max:20000'],
            'jours' => ['required', 'array', 'min:1'],
            'jours.*' => ['in:'.implode(',', array_keys(TransportGroupe::JOURS))],
            'service' => ['required', 'in:'.implode(',', array_keys(TransportGroupe::SERVICES))],
            'heure_arrivee' => ['nullable', 'date_format:H:i'],
            'heure_depart' => ['nullable', 'date_format:H:i'],
            'date_debut' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'date_fin' => ['nullable', 'date_format:Y-m-d', 'after:date_debut'],
            'besoins' => ['nullable', 'string', 'max:2000'],
            'contact_nom' => ['required', 'string', 'max:120'],
            'contact_fonction' => ['nullable', 'string', 'max:120'],
            'contact_tel' => ['required', 'regex:/^\+?\d{8,15}$/'],
            'contact_email' => ['required', 'email', 'max:255'],
        ], [
            'etablissement.required' => 'Indiquez le nom de l’établissement.',
            'commune_etablissement.required' => 'Indiquez la commune de l’établissement.',
            'effectif.required' => 'Indiquez le nombre de personnes à transporter.',
            'effectif.min' => 'Le transport régulier concerne au moins 5 personnes.',
            'jours.required' => 'Cochez au moins un jour.',
            'date_debut.required' => 'Indiquez la date de début souhaitée.',
            'date_debut.after_or_equal' => 'La date de début doit être aujourd’hui ou plus tard.',
            'date_fin.after' => 'La date de fin doit être après la date de début.',
            'contact_nom.required' => 'Indiquez votre nom.',
            'contact_tel.required' => 'Indiquez un numéro joignable.',
            'contact_tel.regex' => 'Numéro invalide. Exemple : 0700000000 ou +2250700000000.',
            'contact_email.required' => 'Indiquez une adresse e-mail pour recevoir le devis.',
        ]);
        if (array_filter(array_map('trim', $zones)) === []) {
            $this->addError('zones', 'Indiquez au moins une commune ou un quartier de ramassage.');

            return null;
        }

        $nettoyer = fn (string $v) => trim(strip_tags($v)) ?: null;
        $t = $gerer->demander(Auth::user(), [
            'type_client' => $this->type_client,
            'etablissement' => (string) $nettoyer($this->etablissement),
            'commune_etablissement' => (string) $nettoyer($this->commune_etablissement),
            'adresse_etablissement' => $nettoyer($this->adresse_etablissement),
            'zones' => $zones,
            'effectif' => (int) $this->effectif,
            'jours' => $this->jours,
            'service' => $this->service,
            'heure_arrivee' => $this->service !== 'soir' ? $this->heure_arrivee : null,
            'heure_depart' => $this->service !== 'matin' ? $this->heure_depart : null,
            'date_debut' => $this->date_debut,
            'date_fin' => $this->date_fin ?: null,
            'besoins' => $nettoyer($this->besoins),
            'contact_nom' => (string) $nettoyer($this->contact_nom),
            'contact_fonction' => $nettoyer($this->contact_fonction),
            'contact_tel' => $this->contact_tel,
            'contact_email' => $this->contact_email,
        ], request()->ip());

        $this->dispatch('ct-conversion', type: 'devis');
        session()->flash('succes', 'Demande envoyée ! Gardez cette page : son lien vous permet de suivre votre devis.');

        return $this->redirect($t->urlSuivi());
    }

    /** @return array<string, string> */
    public static function faq(string $offre): array
    {
        $public = $offre === 'personnel' ? 'vos employés' : 'vos élèves ou étudiants';

        return [
            'Comment fonctionne le ramassage ?' => 'Nous construisons avec vous un ou plusieurs circuits selon les communes où habitent '.$public.' : points de ramassage, horaires de passage le matin et heure de départ le soir. Le même chauffeur assure le circuit chaque jour.',
            'Quel est le prix d’un transport '.($offre === 'personnel' ? 'du personnel' : 'scolaire').' à Abidjan ?' => 'Le tarif est un forfait mensuel qui dépend du nombre de personnes, du nombre de circuits, des distances et des jours de service. Le devis est gratuit et sans engagement.',
            'Quelles communes desservez-vous ?' => 'Toutes les communes d’Abidjan (Abobo, Adjamé, Attécoubé, Cocody, Koumassi, Marcory, Plateau, Port-Bouët, Treichville, Yopougon) ainsi que Bingerville, Anyama, Songon et Grand-Bassam.',
            'Quelle est la durée du contrat ?' => $offre === 'personnel'
                ? 'Au mois, au trimestre ou à l’année, selon vos besoins. Le service peut démarrer en cours d’année.'
                : 'Au mois, au trimestre ou pour toute l’année scolaire ou universitaire, vacances exclues sur demande.',
            'Comment se passe la facturation ?' => 'Une facture mensuelle au nom de l’établissement, réglable par virement ou Mobile Money. Un interlocuteur unique suit votre contrat.',
            'Qui conduit les véhicules ?' => 'Des chauffeurs professionnels CotaTrans, avec la liste des passagers de leur circuit. Vous connaissez le nom et le numéro du chauffeur de chaque véhicule.',
        ];
    }

    public function render()
    {
        $personnel = $this->offre === 'personnel';
        $url = $personnel ? route('regulier.personnel') : route('regulier.scolaire');
        $titre = $personnel
            ? 'Transport du personnel à Abidjan : ramassage des employés en car'
            : 'Transport scolaire et universitaire à Abidjan : ramassage des élèves et étudiants';
        $description = $personnel
            ? 'Transport du personnel à Abidjan : ramassage quotidien de vos employés matin et soir en car ou minicar avec chauffeur, dans toutes les communes. Forfait mensuel, devis gratuit pour entreprises et administrations.'
            : 'Transport scolaire à Abidjan pour écoles, collèges, lycées et universités : ramassage des élèves et étudiants matin et soir dans toutes les communes, en car avec chauffeur. Devis gratuit, forfait mensuel.';
        $nom = $personnel ? 'Transport du personnel' : 'Transport scolaire';

        return view('livewire.regulier.demande', [
            'personnel' => $personnel,
            'faq' => self::faq($this->offre),
            'types' => TransportGroupe::TYPES_CLIENT,
            'joursListe' => TransportGroupe::JOURS,
            'services' => TransportGroupe::SERVICES,
            'communes' => TransportGroupe::COMMUNES_ABIDJAN,
        ])->title($titre)->layoutData([
            'description' => $description,
            'canonical' => $url,
            'jsonld' => [
                Seo::service($titre, $personnel ? 'Transport du personnel' : 'Transport scolaire', $description, $url, ['Abidjan', 'Bingerville', 'Anyama', 'Songon', 'Grand-Bassam']),
                Seo::faq(self::faq($this->offre)),
                Seo::filAriane(['Accueil' => route('home'), $nom => $url]),
            ],
        ]);
    }
}
