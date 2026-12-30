<?php

namespace App\Livewire\Groupes;

use App\Actions\Groupes\GererVoyageGroupe;
use App\Support\Seo;
use App\Support\TransportGroupe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Page publique « Voyage de groupe » (et ses déclinaisons par destination, ex. /voyage-de-groupe/abidjan-bouake) :
 * présentation indexable + formulaire de demande de devis, sans compte obligatoire.
 */
#[Layout('components.layouts.site')]
class Demande extends Component
{
    #[Locked]
    public ?string $destinationSlug = null;

    /** Page « Transport des équipes et des clubs » : même formulaire, présentation à part. */
    #[Locked]
    public bool $equipes = false;

    public string $ville_depart = 'Abidjan';

    public string $lieu_depart = '';

    public string $ville_arrivee = '';

    public string $lieu_arrivee = '';

    public string $jour = '';

    public string $heure = '07:00';

    public bool $aller_retour = true;

    public string $retour_jour = '';

    public string $retour_heure = '16:00';

    public int|string $nb_personnes = '';

    public string $motif = '';

    public string $besoins = '';

    public string $organisation = '';

    public string $contact_nom = '';

    public string $contact_tel = '';

    public string $contact_email = '';

    /** Champ piège anti-robots : doit rester vide. */
    public string $site_web = '';

    public function mount(?string $destination = null): void
    {
        if (request()->routeIs('groupe.equipes')) {
            $this->equipes = true;
            $this->motif = 'sport';
        }
        if ($destination !== null) {
            $dest = TransportGroupe::destination($destination);
            abort_unless($dest, 404);
            $this->destinationSlug = $destination;
            $this->ville_arrivee = $dest['ville'];
        }
        if ($u = Auth::user()) {
            $this->contact_nom = (string) $u->name;
            $this->contact_tel = (string) $u->tel;
            $this->contact_email = (string) $u->email;
        }
    }

    public function envoyer(GererVoyageGroupe $gerer)
    {
        if ($this->site_web !== '') {
            return $this->redirectRoute('groupe.demande');   // robot : rien n'est enregistré
        }
        $this->contact_tel = preg_replace('/[^\d+]/', '', $this->contact_tel) ?? '';
        $this->validate([
            'ville_depart' => ['required', 'string', 'max:80'],
            'lieu_depart' => ['nullable', 'string', 'max:200'],
            'ville_arrivee' => ['required', 'string', 'max:80'],
            'lieu_arrivee' => ['nullable', 'string', 'max:200'],
            'jour' => ['required', 'date_format:Y-m-d'],
            'heure' => ['required', 'date_format:H:i'],
            'retour_jour' => ['nullable', 'required_if:aller_retour,true', 'date_format:Y-m-d'],
            'retour_heure' => ['nullable', 'required_if:aller_retour,true', 'date_format:H:i'],
            'nb_personnes' => ['required', 'integer', 'min:'.GererVoyageGroupe::PERSONNES_MIN, 'max:'.GererVoyageGroupe::PERSONNES_MAX],
            'motif' => ['nullable', 'in:'.implode(',', array_keys(TransportGroupe::MOTIFS))],
            'besoins' => ['nullable', 'string', 'max:1500'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'contact_nom' => ['required', 'string', 'max:120'],
            'contact_tel' => ['required', 'regex:/^\+?\d{8,15}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ], [
            'ville_depart.required' => 'Indiquez la ville de départ.',
            'ville_arrivee.required' => 'Indiquez la destination.',
            'jour.required' => 'Indiquez la date de l’aller.',
            'heure.required' => 'Indiquez l’heure de départ.',
            'retour_jour.required_if' => 'Indiquez la date du retour.',
            'retour_heure.required_if' => 'Indiquez l’heure du retour.',
            'nb_personnes.required' => 'Indiquez le nombre de personnes.',
            'nb_personnes.min' => 'Un voyage de groupe compte au moins '.GererVoyageGroupe::PERSONNES_MIN.' personnes.',
            'nb_personnes.max' => 'Pour plus de '.GererVoyageGroupe::PERSONNES_MAX.' personnes, contactez-nous directement.',
            'contact_nom.required' => 'Indiquez votre nom.',
            'contact_tel.required' => 'Indiquez un numéro joignable.',
            'contact_tel.regex' => 'Numéro invalide. Exemple : 0700000000 ou +2250700000000.',
        ]);

        $nettoyer = fn (string $v) => trim(strip_tags($v)) ?: null;
        $groupe = $gerer->demander(Auth::user(), [
            'ville_depart' => $nettoyer($this->ville_depart),
            'lieu_depart' => $nettoyer($this->lieu_depart),
            'ville_arrivee' => $nettoyer($this->ville_arrivee),
            'lieu_arrivee' => $nettoyer($this->lieu_arrivee),
            'aller_at' => Carbon::createFromFormat('Y-m-d H:i', $this->jour.' '.$this->heure)->toDateTimeString(),
            'aller_retour' => $this->aller_retour,
            'retour_at' => $this->aller_retour && $this->retour_jour && $this->retour_heure
                ? Carbon::createFromFormat('Y-m-d H:i', $this->retour_jour.' '.$this->retour_heure)->toDateTimeString() : null,
            'nb_personnes' => (int) $this->nb_personnes,
            'motif' => $this->motif ?: null,
            'besoins' => $nettoyer($this->besoins),
            'organisation' => $nettoyer($this->organisation),
            'contact_nom' => (string) $nettoyer($this->contact_nom),
            'contact_tel' => $this->contact_tel,
            'contact_email' => $this->contact_email ?: null,
        ], request()->ip());

        $this->dispatch('ct-conversion', type: 'devis');
        session()->flash('succes', 'Demande envoyée ! Gardez cette page : son lien vous permet de suivre votre devis.');

        return $this->redirect($groupe->urlSuivi());
    }

    /** @return array<string, string> */
    public static function faqEquipes(): array
    {
        return [
            'Quelles équipes transportez-vous ?' => 'Football, basket, handball, volley, athlétisme, arts martiaux : clubs, académies, équipes d’entreprise ou d’école, à partir de '.GererVoyageGroupe::PERSONNES_MIN.' personnes. Nous transportons aussi les supporters.',
            'Pouvez-vous nous emmener à un match dans Abidjan ?' => 'Oui. Nous assurons les trajets vers les stades et les terrains d’Abidjan, comme les déplacements vers les autres villes de Côte d’Ivoire.',
            'Le chauffeur attend-il la fin du match ?' => 'Oui, pour un aller-retour le même véhicule vous ramène. Indiquez l’heure prévue de fin de match dans votre demande.',
            'Y a-t-il de la place pour le matériel ?' => 'Indiquez vos sacs et votre matériel dans la demande : nous proposons un véhicule adapté.',
            'Peut-on prévoir toute une saison ?' => 'Oui. Envoyez-nous votre calendrier dans les précisions, nous préparons un devis pour l’ensemble des déplacements.',
            'Combien ça coûte ?' => 'Le prix dépend du trajet, du nombre de personnes et du temps d’attente. Le devis est gratuit et sans engagement.',
        ];
    }

    /** @return array<string, string> */
    public static function faq(?array $dest = null): array
    {
        $trajet = $dest ? 'Abidjan – '.$dest['ville'] : 'votre trajet';

        return [
            'Combien coûte la location d’un car pour '.$trajet.' ?' => 'Le prix dépend de la distance, du nombre de personnes, du type de véhicule et de la formule (aller simple, aller-retour le même jour ou sur plusieurs jours). Envoyez votre demande : vous recevez un devis gratuit et détaillé, sans engagement.',
            'Combien de personnes pouvez-vous transporter ?' => 'À partir de '.GererVoyageGroupe::PERSONNES_MIN.' personnes : minicar pour les petits groupes, car grand confort pour les plus nombreux, et plusieurs véhicules qui voyagent ensemble pour les grands groupes.',
            'Comment se passe le paiement ?' => 'Une fois le devis accepté, vous payez en ligne depuis votre lien de suivi par Wave, Orange Money, MTN, Moov ou carte bancaire. Un acompte peut être proposé. Les entreprises et associations peuvent aussi régler par virement sur accord.',
            'Combien de temps à l’avance faut-il réserver ?' => 'Au moins 24 heures avant le départ. Pour les périodes chargées (fêtes, vacances scolaires, Pâques, week-ends de funérailles), demandez votre devis une à deux semaines à l’avance.',
            'Le chauffeur attend-il le groupe pour le retour ?' => 'Oui, pour un aller-retour le chauffeur vous ramène à l’heure convenue. Pour un séjour de plusieurs jours, indiquez-le dans votre demande : l’hébergement du chauffeur est prévu dans le devis.',
            'Partez-vous d’autres villes qu’Abidjan ?' => 'Oui. Nous organisons des voyages de groupe dans toute la Côte d’Ivoire, au départ d’Abidjan comme d’une autre ville : Yamoussoukro, Bouaké, San-Pédro, Korhogo, Daloa, Man et bien d’autres.',
        ];
    }

    public function render()
    {
        $dest = TransportGroupe::destination($this->destinationSlug);
        $url = $dest ? route('groupe.destination', $dest['slug']) : route($this->equipes ? 'groupe.equipes' : 'groupe.demande');
        $faq = $this->equipes ? self::faqEquipes() : self::faq($dest);

        if ($this->equipes) {
            $titre = 'Transport des équipes sportives et des clubs à Abidjan';
            $description = 'Location de car avec chauffeur pour équipes et clubs à Abidjan et en Côte d’Ivoire : matchs, stades, tournois, stages et supporters. Devis gratuit.';
        } elseif ($dest) {
            $titre = 'Location de car Abidjan – '.$dest['ville'].' pour voyage de groupe';
            $description = 'Voyage de groupe Abidjan – '.$dest['ville'].' (environ '.$dest['km'].' km) : location de car ou minicar avec chauffeur pour famille, entreprise, église, école ou équipe sportive. Devis gratuit, paiement Mobile Money.';
        } else {
            $titre = 'Voyage de groupe en car en Côte d’Ivoire : location de car avec chauffeur';
            $description = 'Location de car avec chauffeur pour vos voyages de groupe en Côte d’Ivoire : Abidjan – Yamoussoukro, Bouaké, San-Pédro, Korhogo… Mariages, funérailles, séminaires, sorties scolaires. Devis gratuit en 2 minutes.';
        }

        $fil = ['Accueil' => route('home')] + ($this->equipes ? ['Transport des équipes et des clubs' => $url] : ['Voyage de groupe' => route('groupe.demande')]);
        if ($dest) {
            $fil['Abidjan – '.$dest['ville']] = $url;
        }
        $zones = $dest ? ['Abidjan', $dest['ville'], 'Côte d’Ivoire'] : ['Abidjan', 'Yamoussoukro', 'Bouaké', 'San-Pédro', 'Korhogo', 'Daloa', 'Man', 'Côte d’Ivoire'];

        return view('livewire.groupes.demande', [
            'dest' => $dest,
            'faq' => $faq,
            'villes' => TransportGroupe::VILLES,
            'motifs' => TransportGroupe::MOTIFS,
            'destinations' => collect(TransportGroupe::DESTINATIONS)->keys()->map(fn ($s) => TransportGroupe::destination($s))->all(),
        ])->title($titre)->layoutData([
            'description' => $description,
            'canonical' => $url,
            'jsonld' => [
                Seo::service($titre, $this->equipes ? 'Transport d’équipes sportives' : 'Location de car avec chauffeur pour voyage de groupe', $description, $url, $zones),
                Seo::faq($faq),
                Seo::filAriane($fil),
            ],
        ]);
    }
}
