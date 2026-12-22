<?php

namespace App\Livewire\Reservations;

use App\Actions\Reservations\CreateReservation;
use App\Enums\UserRole;
use App\Models\Evenement;
use App\Models\Setting;
use App\Models\User;
use App\Support\Noms;
use App\Support\Notifier;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.site')]
class Create extends Component
{
    public Evenement $evenement;

    public string $canal = 'transport';

    public int|string $depart_id = 0;

    public int|string $zone_id = 0;

    public int|string $type_billet_id = 0;

    /** Événement sur plusieurs jours : le jour choisi (AAAA-MM-JJ). Vide pour un événement d'un seul jour. */
    public string $jour = '';

    public int $quantite = 1;

    /** Noms des personnes (un par place). « Pour moi » : une seule place, au nom du compte. */
    public array $passagers = [''];

    /** Numéros WhatsApp des invités, facultatifs : pour leur envoyer leur billet en un geste. */
    public array $telephones = [''];

    /** true : un seul billet, au nom du client ; false : tous les billets sont pour d'autres personnes. */
    public bool $pourMoi = true;

    /** Réservation où le client a déjà un billet à son nom pour ce trajet (vide sinon). */
    #[\Livewire\Attributes\Locked]
    public string $dejaRef = '';

    /** Repris côté navigateur pour ajouter/retirer des passagers instantanément (sans aller-retour serveur). */
    public int $prixU = 0;

    public int $maxQte = 1;

    /** Places libres dans le véhicule choisi : au-delà, le groupe aura un véhicule supplémentaire. */
    public int $reste = 0;

    /** Identification du passager non connecté : « inscription » ou « connexion ». */
    public string $mode = 'inscription';

    public string $nom = '';

    public string $tel = '';

    public string $email = '';

    public string $password = '';

    /** Événement privé protégé par un code pas encore saisi : la page ne montre que le champ du code. */
    #[\Livewire\Attributes\Locked]
    public bool $verrouille = false;

    public string $code = '';

    public function mount(?Evenement $evenement = null, ?string $jeton = null): void
    {
        if ($jeton !== null) {
            // Lien privé : jeton exact, lien actif, non expiré, événement publié. Sinon 404 (on ne dit pas pourquoi).
            $evenement = Evenement::query()->where('visibilite', 'prive')->where('jeton_acces', $jeton)->first();
            abort_unless($evenement && $evenement->lienValide(), 404);
            if ($evenement->exigeCode() && ! $evenement->accesAccorde()) {
                $this->verrouille = true;
            } else {
                $evenement->accorderAcces();
            }
        } else {
            // Adresse publique : jamais pour un événement privé (même si quelqu'un devine son adresse).
            abort_unless($evenement && $evenement->statut === 'publie' && ! $evenement->estPrive(), 404);
        }
        $this->evenement = $evenement;

        $draft = session('reservation_draft');
        if (is_array($draft) && (int) ($draft['evenement_id'] ?? 0) === $evenement->id) {
            $this->canal = $draft['type'] ?? 'transport';
            $this->depart_id = $draft['depart_id'] ?? 0;
            $this->zone_id = $draft['zone_id'] ?? 0;
            $this->type_billet_id = $draft['type_billet_id'] ?? 0;
            $this->quantite = (int) ($draft['quantite'] ?? 1);
            $this->passagers = array_values((array) ($draft['passagers'] ?? ['']));
            $this->telephones = array_values((array) ($draft['telephones'] ?? ['']));
            $this->pourMoi = ! ($draft['pour_tiers'] ?? false) && $this->quantite <= 1;
        }

        $this->assurerSelection();
    }

    public function updatedCanal(): void
    {
        $this->quantite = 1;
        $this->assurerSelection();
    }

    public function updatedDepartId(): void
    {
        $this->zone_id = 0;
        $this->assurerSelection();
    }

    public function updatedTypeBilletId(): void
    {
        $this->assurerSelection();
    }

    /*
     * Sélections par boutons (wire:click) plutôt que par boutons radio masqués :
     * sur iPhone, Safari ne transmettait pas toujours le changement d'arrêt, et le prix restait l'ancien.
     */
    public function choisirDepart(int $id): void
    {
        if ($this->departs->contains('id', $id) && (int) $this->depart_id !== $id) {
            $this->depart_id = $id;
            $this->updatedDepartId();
        }
    }

    public function choisirJour(string $jour): void
    {
        if ($this->jours->contains($jour) && $this->jour !== $jour) {
            $this->jour = $jour;
            $this->depart_id = 0;
            $this->zone_id = 0;
            $this->type_billet_id = 0;
            $this->assurerSelection();
        }
    }

    /** Jours de l'événement où il y a quelque chose à réserver (vide si l'événement dure un seul jour). */
    #[Computed]
    public function jours(): Collection
    {
        if (! $this->evenement->surPlusieursJours()) {
            return collect();
        }
        $departs = $this->tousDeparts;
        $types = $this->tousTypesBillets;

        return $this->evenement->joursListe()->map(fn ($j) => $j->toDateString())
            ->filter(fn (string $j) => $departs->contains(fn ($d) => $this->jourDuDepart($d) === $j)
                || $types->contains(fn ($t) => ! $t->jour || $t->jour->toDateString() === $j))
            ->values();
    }

    /** Jour de l'événement que dessert un départ : le premier jour à partir de sa date (un car de la veille au soir va au jour suivant). */
    public function jourDuDepart($depart): string
    {
        return \App\Actions\Departs\CopierDepartsVersJour::jourDuDepart($this->evenement, $depart);
    }

    public function choisirArret(int $zoneId): void
    {
        if ($this->tarifs->contains('zone_id', $zoneId)) {
            $this->zone_id = $zoneId;
            $this->assurerSelection();
        }
    }

    public function choisirCategorie(int $id): void
    {
        if ($this->typesBillets->contains('id', $id)) {
            $this->type_billet_id = $id;
            $this->assurerSelection();
        }
    }

    /** Départs du jour choisi (tous les départs pour un événement d'un seul jour). */
    #[Computed]
    public function departs(): Collection
    {
        return $this->jour === '' ? $this->tousDeparts
            : $this->tousDeparts->filter(fn ($d) => $this->jourDuDepart($d) === $this->jour)->values();
    }

    #[Computed]
    public function tousDeparts(): Collection
    {
        return $this->evenement->departs()
            ->ouverts()
            ->where('depart_at', '>', now())
            ->orderBy('depart_at')
            ->with(['vehicule', 'itineraire', 'tarifs' => fn ($t) => $t->where('actif', true)->with('zone')])
            ->get()
            ->filter(fn ($d) => $d->tarifs->isNotEmpty())
            ->each(fn ($d) => \App\Support\Tarification::preparer($d))
            ->values();
    }

    #[Computed]
    public function depart(): mixed
    {
        return $this->departs->firstWhere('id', (int) $this->depart_id);
    }

    #[Computed]
    public function tarifs(): Collection
    {
        return $this->depart?->tarifs ?? collect();
    }

    #[Computed]
    public function tarif(): mixed
    {
        return $this->tarifs->firstWhere('zone_id', (int) $this->zone_id);
    }

    /** Catégories de billets valables le jour choisi : celles de ce jour et les pass (sans jour). */
    #[Computed]
    public function typesBillets(): Collection
    {
        return $this->jour === '' ? $this->tousTypesBillets
            : $this->tousTypesBillets->filter(fn ($t) => ! $t->jour || $t->jour->toDateString() === $this->jour)->values();
    }

    #[Computed]
    public function tousTypesBillets(): Collection
    {
        return $this->evenement->typesBillets()
            ->where('actif', true)
            ->orderBy('ordre')->orderBy('id')
            ->get()
            ->filter(fn ($t) => $t->enVente())
            ->values();
    }

    #[Computed]
    public function typeBillet(): mixed
    {
        return $this->typesBillets->firstWhere('id', (int) $this->type_billet_id);
    }

    #[Computed]
    public function prixUnitaire(): int
    {
        return $this->canal === 'transport'
            ? (int) ($this->tarif?->prixApplique() ?? 0)
            : (int) ($this->typeBillet?->prix ?? 0);
    }

    #[Computed]
    public function maxParCommande(): int
    {
        return $this->canal === 'transport'
            ? (int) ($this->depart?->max_par_commande ?? 8)
            : (int) ($this->typeBillet?->max_par_commande ?? 2);
    }

    #[Computed]
    public function restant(): int
    {
        return $this->canal === 'transport'
            ? (int) ($this->depart?->placesRestantes() ?? 0)
            : (int) ($this->typeBillet?->placesRestantes() ?? 0);
    }

    /** Une commande plus grande que les places restantes est acceptée (véhicule supplémentaire). */
    #[Computed]
    public function renfort(): bool
    {
        return $this->canal === 'transport' && (bool) $this->depart?->accepteRenfort();
    }

    #[Computed]
    public function maxPossible(): int
    {
        if ($this->renfort) {
            return $this->maxParCommande;
        }

        return max(0, min($this->maxParCommande, $this->restant));
    }

    #[Computed]
    public function open(): bool
    {
        return (string) Setting::get('site_ouvert', '1') === '1';
    }

    /** « Pour moi » : un seul billet, au nom du compte. Les noms saisis pour d'autres ne suivent pas. */
    private function limiterAMoi(): void
    {
        if ($this->pourMoi) {
            [$this->quantite, $this->passagers, $this->telephones] = [1, [''], ['']];
        }
    }

    public function updatedPourMoi(): void
    {
        $this->limiterAMoi();
        $this->reperer();
    }

    public function increment(): void
    {
        if (! $this->pourMoi && $this->quantite < $this->maxPossible) {
            $this->quantite++;
        }
        $this->ajusterPassagers();
    }

    public function decrement(): void
    {
        if ($this->quantite > 1) {
            $this->quantite--;
        }
        $this->ajusterPassagers();
    }

    /** Retire un passager précis (et donc une place). */
    public function retirerPassager(int $index): void
    {
        if ($this->quantite <= 1 || $index < 0 || $index >= count($this->passagers)) {
            return;
        }
        array_splice($this->passagers, $index, 1);
        array_splice($this->telephones, $index, 1);
        $this->quantite--;
        $this->ajusterPassagers();
    }

    /** Une ligne de nom par place. */
    private function ajusterPassagers(): void
    {
        $this->passagers = array_slice(array_pad(array_values($this->passagers), $this->quantite, ''), 0, $this->quantite);
        $this->telephones = array_slice(array_pad(array_values($this->telephones), $this->quantite, ''), 0, $this->quantite);
    }

    /** Jour concerné par le choix en cours (null pour un événement d'un seul jour). */
    private function jourChoisi(): ?string
    {
        return $this->canal === 'transport' ? ($this->jour ?: null) : $this->typeBillet?->jour?->toDateString();
    }

    /** Le client a-t-il déjà son billet pour ce trajet ? Si oui, cette réservation est proposée pour quelqu'un d'autre. */
    private function reperer(): void
    {
        $avant = $this->dejaRef;
        $deja = ($u = Auth::user()) ? Noms::dejaReserves($u, $this->evenement, $this->canal, $this->jourChoisi()) : [];
        $this->dejaRef = $u ? (string) ($deja[Noms::cle($u->name)] ?? null)?->ref : '';
        if ($this->dejaRef !== '' && $this->pourMoi) {
            $this->pourMoi = false;
            if (Noms::cle($this->passagers[0] ?? '') === Noms::cle($u->name)) {
                $this->passagers[0] = '';
            }
        } elseif ($avant !== '' && $this->dejaRef === '' && trim(implode('', $this->passagers)) === '') {
            // Autre jour, sans billet à son nom : on repropose « Pour moi », sauf si des noms sont déjà écrits.
            $this->pourMoi = true;
            $this->limiterAMoi();
        }
    }

    /** Un nom = un billet : refuse deux fois la même personne dans la commande, ou une personne qui a déjà son billet. */
    private function verifierDoublons(User $user, array $noms): void
    {
        $deja = Noms::dejaReserves($user, $this->evenement, $this->canal, $this->jourChoisi());
        $vus = [];
        $erreurs = [];
        foreach ($noms as $i => $nom) {
            $cle = Noms::cle($nom);
            if ($cle === '') {
                continue;   // alphabet non reconnu : on ne compare pas
            }
            if (isset($vus[$cle])) {
                $erreurs["passagers.$i"] = 'La personne '.($i + 1).' a le même nom que la personne '.($vus[$cle] + 1).'. Écrivez le nom de chaque personne (ajoutez un deuxième prénom si deux personnes ont le même nom).';
            } elseif ($r = $deja[$cle] ?? null) {
                $etat = $r->statut === \App\Enums\ReservationStatus::APayer && ! $r->jour_j_at ? 'une réservation à payer' : 'un billet';
                $erreurs["passagers.$i"] = $cle === Noms::cle($user->name)
                    ? 'Vous avez déjà '.$etat.' à votre nom pour ce trajet ('.$r->ref.'). C’est pour quelqu’un d’autre ? Écrivez son nom à la place du vôtre.'
                    : 'Il y a déjà '.$etat.' au nom de '.$nom.' pour ce trajet ('.$r->ref.'). C’est pour quelqu’un d’autre ? Changez le nom (ajoutez un deuxième prénom si deux personnes ont le même nom).';
            }
            $vus[$cle] ??= $i;
        }
        if ($erreurs) {
            $this->reperer();
            $this->dispatch('voir-passagers');
            throw ValidationException::withMessages($erreurs);
        }
    }

    /** Code d'accès d'un événement privé : 8 essais par minute et par adresse IP. */
    public function verifierCode(): void
    {
        $this->resetErrorBag();
        $cle = 'code-prive:'.$this->evenement->id.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($cle, 8)) {
            throw ValidationException::withMessages(['code' => 'Trop d’essais. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.']);
        }
        $attendu = (string) $this->evenement->code_acces;
        if (! $this->evenement->lienValide() || $attendu === '' || ! hash_equals(Str::lower(trim($attendu)), Str::lower(trim($this->code)))) {
            RateLimiter::hit($cle, 60);
            throw ValidationException::withMessages(['code' => 'Code d’accès incorrect.']);
        }
        RateLimiter::clear($cle);
        $this->evenement->accorderAcces();
        $this->verrouille = false;
        $this->code = '';
        $this->assurerSelection();
    }

    public function reserve(CreateReservation $create)
    {
        // Événement privé : le lien doit toujours être valide (il a pu être désactivé ou régénéré entre-temps).
        abort_unless(! $this->verrouille && $this->evenement->accesAccorde(), 403, 'Ce lien d’accès n’est plus valide.');
        // Le départ (ou la catégorie de billet) choisi doit être proposé sur CETTE page.
        if (($this->canal === 'transport' && ! $this->departs->contains('id', (int) $this->depart_id))
            || ($this->canal !== 'transport' && ! $this->typesBillets->contains('id', (int) $this->type_billet_id))) {
            throw ValidationException::withMessages(['depart_id' => 'Ce départ n’est plus disponible. Rechargez la page.']);
        }
        $this->limiterAMoi();
        $this->quantite = max(1, min((int) $this->quantite, max(1, $this->maxPossible)));
        $this->ajusterPassagers();
        // Le nom est la seule preuve qu'un invité voyage : obligatoire pour chaque personne.
        $this->telephones = array_map(fn ($t) => preg_replace('/[^\d+]/', '', (string) $t) ?? '', $this->telephones);
        $regles = ['passagers' => ['array'], 'passagers.0' => ['nullable', 'string', 'max:120'],
            'telephones' => ['array'], 'telephones.*' => ['nullable', 'regex:/^\+?\d{8,15}$/']];
        $messages = ['telephones.*.regex' => 'Numéro WhatsApp invalide. Exemple : 0700000000. Vous pouvez aussi le laisser vide.'];
        foreach (array_keys($this->passagers) as $i) {
            if ($i === 0 && $this->pourMoi) {
                continue;
            }
            $regles["passagers.$i"] = ['required', 'string', 'max:120', function (string $attr, mixed $valeur, \Closure $fail) use ($i) {
                if (mb_strlen(preg_replace('/[^\pL]/u', '', (string) $valeur)) < 2) {
                    $fail('Écrivez le nom et le prénom de la personne '.($i + 1).'.');
                }
            }];
            $messages["passagers.$i.required"] = 'Écrivez le nom et le prénom de la personne '.($i + 1).'.';
            $messages["passagers.$i.max"] = 'Le nom d’une personne ne doit pas dépasser 120 caractères.';
        }
        $this->validate($regles, $messages);

        $choix = [
            'type' => $this->canal,
            'evenement_id' => $this->evenement->id,
            'depart_id' => (int) $this->depart_id,
            'zone_id' => (int) $this->zone_id,
            'type_billet_id' => (int) $this->type_billet_id,
            'quantite' => $this->quantite,
            'passagers' => $this->passagers,
            'telephones' => $this->telephones,
            'pour_tiers' => ! $this->pourMoi,
        ];

        if (! Auth::check()) {
            session(['reservation_draft' => $choix]);

            try {
                $this->identifier();
            } catch (ValidationException $e) {
                // Fait vibrer et remonter le bloc d'inscription pour attirer l'attention.
                $this->dispatch('attirer-inscription');
                throw $e;
            }
        }

        if ($this->pourMoi) {
            $choix['passagers'][0] = Auth::user()->name;
        }
        $this->verifierDoublons(Auth::user(), $choix['passagers']);

        $reservation = $create->handle(Auth::user(), $choix);
        session()->forget('reservation_draft');
        session()->flash('ct_conversion', 'reservation');

        Notifier::reservationCreee($reservation);

        return $this->redirectRoute('reservations.show', $reservation);
    }

    /** Crée le compte ou connecte le passager sans quitter la page. */
    private function identifier(): void
    {
        if ($this->mode === 'connexion') {
            $this->validate([
                'email' => ['required', 'email'],
                'password' => ['required', 'string'],
            ], [
                'email.required' => 'Saisissez votre adresse e-mail.',
                'password.required' => 'Saisissez votre mot de passe.',
            ]);

            $cle = 'login:'.Str::lower($this->email).'|'.request()->ip();
            if (RateLimiter::tooManyAttempts($cle, 5)) {
                throw ValidationException::withMessages([
                    'email' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.',
                ]);
            }

            if (! Auth::attempt(['email' => Str::lower($this->email), 'password' => $this->password, 'actif' => true], true)) {
                RateLimiter::hit($cle);
                throw ValidationException::withMessages([
                    'email' => 'E-mail ou mot de passe incorrect.',
                ]);
            }

            RateLimiter::clear($cle);
            session()->regenerate();
            $this->password = '';

            return;
        }

        // Création de compte en masse : 10 comptes par heure et par adresse IP au maximum.
        $cleCreation = 'creation-compte:'.request()->ip();
        if (RateLimiter::tooManyAttempts($cleCreation, 10)) {
            throw ValidationException::withMessages([
                'email' => 'Trop de comptes créés depuis cette connexion. Réessayez plus tard.',
            ]);
        }

        $this->tel = preg_replace('/[^\d+]/', '', $this->tel) ?? '';
        $this->email = Str::lower(trim($this->email));

        $this->validate([
            'nom' => ['required', 'string', 'max:120'],
            'tel' => ['required', 'string', 'regex:/^\+?\d{8,15}$/'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults()],
        ], [
            'nom.required' => 'Indiquez votre nom complet.',
            'tel.required' => 'Indiquez votre numéro WhatsApp / mobile.',
            'tel.regex' => 'Numéro invalide. Exemple : 0700000000 ou +2250700000000.',
            'email.required' => 'Indiquez votre e-mail pour recevoir vos billets.',
            'email.email' => 'Adresse e-mail invalide.',
            'email.unique' => 'Un compte existe déjà avec cet e-mail. Choisissez « J’ai déjà un compte ».',
            'password.required' => 'Choisissez un mot de passe.',
        ], [
            'password' => 'mot de passe',
        ]);

        RateLimiter::hit($cleCreation, 3600);

        $user = User::create([
            'name' => $this->nom,
            'tel' => $this->tel,
            'email' => $this->email,
            'password' => Hash::make($this->password),
            'role' => UserRole::Client->value,
            'actif' => true,
        ]);

        event(new Registered($user));
        Auth::login($user, true);
        session()->regenerate();
        $this->password = '';
    }

    public function render()
    {
        $evt = $this->evenement;
        if ($this->verrouille) {
            return view('livewire.reservations.acces-code')
                ->title('Accès privé · '.$evt->titre)
                ->layoutData(['noindex' => true, 'canonical' => $evt->urlPublique()]);
        }
        $prixMin = $this->departs->flatMap->tarifs->map->prixApplique()->min();
        $date = $evt->debut_at->locale('fr')->translatedFormat('j F Y');

        return view('livewire.reservations.create')
            ->title('Transport '.$evt->titre.' · '.$date)
            ->layoutData([
                'description' => 'Transport aller-retour en car pour '.$evt->titre.' ('.$evt->lieu.', '.$evt->ville.', '.$date.')'
                    .($prixMin ? ', dès '.number_format((int) $prixMin, 0, ',', ' ').' FCFA' : '')
                    .'. Ramassage dans votre quartier, paiement Mobile Money, billet QR. Réservez sur CotaTrans.',
                'ogImage' => $evt->imageUrl() ? url($evt->imageUrl()) : null,
                'ogType' => 'event',
                'canonical' => $evt->urlPublique(),
                'noindex' => $evt->estPrive(),
                'jsonld' => $evt->estPrive() ? [] : [$this->jsonLdEvenement($prixMin)],
            ]);
    }

    /** Données structurées schema.org/Event : aide Google à afficher l'événement dans ses résultats. */
    private function jsonLdEvenement(mixed $prixMin): array
    {
        $evt = $this->evenement;

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $evt->titre,
            'description' => $evt->accroche ?: Str::limit((string) $evt->description, 300),
            'startDate' => $evt->debut_at->toIso8601String(),
            'endDate' => $evt->fin_at?->toIso8601String(),
            'eventStatus' => $evt->statut === 'annule' ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'image' => $evt->imageUrl() ? [url($evt->imageUrl())] : null,
            'location' => [
                '@type' => 'Place',
                'name' => $evt->lieu,
                'address' => ['@type' => 'PostalAddress', 'addressLocality' => $evt->ville, 'addressCountry' => 'CI'],
            ],
            'organizer' => ['@type' => 'Organization', 'name' => 'CotaTrans', 'url' => url('/')],
            'offers' => $prixMin ? [
                '@type' => 'Offer',
                'name' => 'Transport aller-retour',
                'price' => (int) $prixMin,
                'priceCurrency' => 'XOF',
                'availability' => $this->departs->contains(fn ($d) => $d->placesRestantes() > 0 || $d->accepteRenfort()) ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
                'url' => $evt->urlPublique(),
                'validFrom' => $evt->created_at?->toIso8601String(),
            ] : null,
        ]);
    }

    private function assurerSelection(): void
    {
        // Jour : garder celui choisi s'il est proposé, sinon celui du départ ou du billet déjà choisi, sinon le premier.
        if ($this->jours->isEmpty()) {
            $this->jour = '';
        } elseif (! $this->jours->contains($this->jour)) {
            $d = $this->tousDeparts->firstWhere('id', (int) $this->depart_id);
            $t = $this->tousTypesBillets->firstWhere('id', (int) $this->type_billet_id);
            $voulu = $d ? $this->jourDuDepart($d) : $t?->jour?->toDateString();
            $this->jour = $this->jours->contains($voulu) ? $voulu : $this->jours->first();
        }
        unset($this->departs, $this->typesBillets, $this->depart, $this->tarifs, $this->tarif, $this->typeBillet);

        if ($this->canal === 'transport' && $this->departs->isEmpty() && $this->typesBillets->isNotEmpty()) {
            $this->canal = 'billet';
        } elseif ($this->canal === 'billet' && $this->typesBillets->isEmpty() && $this->departs->isNotEmpty()) {
            $this->canal = 'transport';
        }

        if ($this->canal === 'transport') {
            if (! $this->depart && $this->departs->isNotEmpty()) {
                $premier = $this->departs->first(fn ($d) => $d->placesRestantes() > 0) ?? $this->departs->first();
                $this->depart_id = $premier->id;
                unset($this->depart, $this->tarifs, $this->tarif);
            }

            if (! $this->tarif && $this->tarifs->isNotEmpty()) {
                $principal = $this->tarifs->firstWhere('principal', true) ?? $this->tarifs->first();
                $this->zone_id = $principal->zone_id;
                unset($this->tarif);
            }
        } elseif (! $this->typeBillet && $this->typesBillets->isNotEmpty()) {
            $this->type_billet_id = $this->typesBillets->first()->id;
            unset($this->typeBillet);
        }

        unset($this->prixUnitaire, $this->maxParCommande, $this->restant, $this->renfort, $this->maxPossible);
        $this->limiterAMoi();
        $this->quantite = max(1, min($this->quantite, max(1, $this->maxPossible)));
        $this->ajusterPassagers();
        $this->reperer();
        $this->prixU = $this->prixUnitaire;
        $this->maxQte = max(1, $this->maxPossible);
        $this->reste = $this->restant;
    }
}
