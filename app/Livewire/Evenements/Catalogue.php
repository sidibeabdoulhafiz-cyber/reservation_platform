<?php

namespace App\Livewire\Evenements;

use App\Enums\ReservationStatus;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.site')]
class Catalogue extends Component
{
    /** Recherche libre : nom de l'événement, lieu ou ville. */
    #[Url(as: 'q', except: '')]
    public string $q = '';

    /** Filtre de période : tout, semaine, mois. */
    #[Url(as: 'quand', except: 'tout')]
    public string $quand = 'tout';

    /** Catégorie : concert, festival, match, sortie. */
    #[Url(as: 'cat', except: '')]
    public string $cat = '';

    public function updatedCat(): void
    {
        if (! array_key_exists($this->cat, Evenement::CATEGORIES)) {
            $this->cat = '';
        }
    }

    public function updatedQuand(): void
    {
        if (! in_array($this->quand, ['tout', 'semaine', 'mois'], true)) {
            $this->quand = 'tout';
        }
    }

    public function effacer(): void
    {
        $this->reset('q', 'quand', 'cat');
    }

    #[Computed]
    public function evenements(): Collection
    {
        $q = trim($this->q);

        return Evenement::visibles()
            ->where(fn ($w) => $w->whereNull('fin_at')->where('debut_at', '>=', now()->subHours(6))
                ->orWhere('fin_at', '>=', now()))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s
                ->where('titre', 'like', '%'.$q.'%')
                ->orWhere('lieu', 'like', '%'.$q.'%')
                ->orWhere('ville', 'like', '%'.$q.'%')))
            ->when(array_key_exists($this->cat, Evenement::CATEGORIES), fn ($w) => $w->where('categorie', $this->cat))
            ->when($this->quand === 'semaine', fn ($w) => $w->where('debut_at', '<=', now()->addDays(7)->endOfDay()))
            ->when($this->quand === 'mois', fn ($w) => $w->where('debut_at', '<=', now()->addDays(31)->endOfDay()))
            ->with([
                'departs' => fn ($d) => $d->ouverts()->with(['tarifs' => fn ($t) => $t->where('actif', true)]),
                'typesBillets' => fn ($t) => $t->where('actif', true),
            ])
            ->ordreSite()
            ->get();
    }

    /** Promotions en cours ou qui commencent bientôt, mises en avant dès l'arrivée sur l'accueil. */
    #[Computed]
    public function promos(): Collection
    {
        return \App\Models\Promotion::aAnnoncer();
    }

    /** Diapositives du carrousel de l'accueil (vide = bannière de présentation seule). */
    #[Computed]
    public function diapositives(): Collection
    {
        return \App\Models\Diapositive::visibles()
            ->with(['evenement' => fn ($e) => $e->with(['departs' => fn ($d) => $d->ouverts()->with(['tarifs' => fn ($t) => $t->where('actif', true)])])])
            ->limit(8)->get()
            ->filter(fn ($d) => $d->type === 'libre' ? filled($d->titre) || $d->image_path : $d->evenement)
            ->values();
    }

    /** Nombre d'événements à venir par catégorie (pour n'afficher que les filtres utiles). */
    #[Computed]
    public function categories(): array
    {
        $compte = Evenement::visibles()
            ->where(fn ($w) => $w->whereNull('fin_at')->where('debut_at', '>=', now()->subHours(6))->orWhere('fin_at', '>=', now()))
            ->whereNotNull('categorie')
            ->selectRaw('categorie, COUNT(*) as n')->groupBy('categorie')->pluck('n', 'categorie');

        return collect(Evenement::CATEGORIES)
            ->map(fn ($lib, $cle) => ['lib' => $lib, 'n' => (int) ($compte[$cle] ?? 0)])
            ->filter(fn ($c, $cle) => $c['n'] > 0 || $cle === $this->cat)
            ->all();
    }

    /** Réservation en attente de paiement / vérification, pour proposer de la reprendre. */
    #[Computed]
    public function enCours(): \Illuminate\Support\Collection
    {
        if (! Auth::check()) {
            return collect();
        }

        return Auth::user()->reservations()
            ->with(['depart.evenement', 'typeBillet.evenement', 'zone'])
            ->whereIn('statut', [ReservationStatus::APayer->value, ReservationStatus::EnVerification->value])
            ->where(fn ($q) => $q->whereNull('jour_j_at')->orWhere('statut', ReservationStatus::EnVerification->value))
            ->latest('id')
            ->get();
    }

    /** Photo de la bannière : réglée dans l'admin, sinon public/images/hero.jpg, sinon aucune. */
    #[Computed]
    public function heroImage(): ?string
    {
        if ($chemin = Setting::get('hero_image')) {
            return Storage::disk('public')->url($chemin);
        }

        return is_file(public_path('images/hero.jpg')) ? asset('images/hero.jpg') : null;
    }

    public function render()
    {
        return view('livewire.evenements.catalogue')
            ->title('')
            ->layoutData([
                'description' => 'CotaTrans : réservez votre transport aller-retour en car pour vos événements et sorties à Abidjan (concerts, festivals, matchs, journées récréatives). Ramassage près de chez toi, paiement Mobile Money, billet QR.',
                'canonical' => route('home'),
            ]);
    }
}
