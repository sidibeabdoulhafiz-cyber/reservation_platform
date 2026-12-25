<?php

namespace App\Livewire\Trajet;

use App\Models\Reservation;
use App\Support\Approche;
use App\Support\Discussion;
use App\Support\Repere;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Onglet « Mon trajet » : le passager suit son car (carte, distance, approche), voit le véhicule
 * (couleur, plaque, chauffeur) et ouvre Google Maps pour rejoindre son arrêt ou le car.
 * Sa propre position reste dans son téléphone.
 */
#[Layout('components.layouts.site')]
#[Title('Mon trajet')]
class MonTrajet extends Component
{
    #[Url(as: 'r')]
    public string $ref = '';

    /** Réservations payées ou à payer le jour J dont le voyage n'est pas terminé. */
    #[Computed]
    public function trajets(): Collection
    {
        return Auth::user()->reservations()
            ->with(['depart.evenement', 'depart.vehicule', 'depart.conducteur', 'depart.controleur', 'depart.controleur2', 'depart.tarifs.zone', 'zone'])
            ->attendues()->dansLeVehicule()
            ->whereNotNull('depart_id')
            ->whereHas('depart', fn ($q) => $q->where('statut', '!=', 'annule')
                ->where(fn ($q) => $q->where('retour_at', '>', now())
                    ->orWhere(fn ($q) => $q->whereNull('retour_at')->where('depart_at', '>', now()->subHours(12)))))
            ->get()
            ->sortBy(fn (Reservation $r) => $r->depart->depart_at)
            ->values();
    }

    #[Computed]
    public function actuel(): ?Reservation
    {
        return $this->trajets->firstWhere('ref', $this->ref) ?? $this->trajets->first();
    }

    /** Ce que voit la carte. Aucune donnée sur les autres passagers. */
    public function donnees(?Reservation $r): ?array
    {
        if (! $r) {
            return null;
        }
        $d = $r->depart;
        $arret = $d->tarifs->firstWhere('zone_id', $r->zone_id);
        $car = $d->positionRecente();
        $v = $d->vehicule;
        $controleur = $d->controleurs()->first(fn ($u) => filled($u->tel));
        // Numéro à appeler : le contrôleur de ce départ, sinon le chauffeur (seulement pour les passagers payés de ce départ).
        [$telQui, $tel] = match (true) {
            $controleur !== null => ['le contrôleur', $controleur->tel],
            filled($d->conducteur?->tel) => ['le chauffeur', $d->conducteur->tel],
            filled($v?->chauffeur_tel) => ['le chauffeur', $v->chauffeur_tel],
            default => [null, null],
        };

        return [
            'ref' => $r->ref,
            'etat' => match (true) {
                (bool) $d->arrive_at => 'arrive',
                $d->enRoute() => 'en_route',
                default => 'a_venir',
            },
            'departIso' => $d->depart_at->toIso8601String(),
            'heureArret' => $arret?->heure() ?? $d->depart_at->format('H\hi'),
            'arret' => [
                'nom' => $r->zone?->nom ?? 'Votre arrêt',
                'repere' => $arret?->point_rdv,
                'lat' => $arret?->lat !== null ? (float) $arret->lat : null,
                'lng' => $arret?->lng !== null ? (float) $arret->lng : null,
            ],
            'car' => $car,
            'approche' => $car && $arret ? Approche::pour($d, $arret, Approche::zonesAttendues($d)) : null,
            'carPres' => $car ? Repere::pres($car['lat'], $car['lng']) : null,
            'majA' => now()->format('H\\hi'),
            'evenement' => ['titre' => $d->evenement?->titre, 'lieu' => $d->evenement?->lieu, 'heure' => $d->evenement?->debut_at?->format('H\\hi')],
            'retour' => $d->retourTexte('H\\hi'),
            'vehicule' => [
                'existe' => (bool) $v,
                'couleurNom' => $v ? ucfirst($v->couleurNom()) : null,
                'nom' => $v?->nom ?? 'Car CotaTrans',
                'couleur' => $v?->couleurSure() ?? '#FB7212',
                'plaque' => $v?->immatriculation,
                'chauffeur' => $d->conducteur?->name ?? $v?->chauffeur_nom,
                'photo' => $d->conducteur?->photoUrl(),
                'photoVehicule' => $v?->photoUrl(),
                'marque' => $v?->marque_modele,
                'tel' => $tel,
                'telQui' => $telQui,
            ],
        ];
    }

    public function render()
    {
        $data = $this->donnees($this->actuel);
        if ($data) {
            $this->dispatch('trajet-maj', data: $data);
        }

        return view('livewire.trajet.mon-trajet', [
            'data' => $data, 'r' => $r = $this->actuel,
            // Messages non lus de l'agent ; null : discussion fermée.
            'discussion' => $r && Discussion::ouverte($r->depart) ? Discussion::fil($r->depart_id, $r->user_id)->where('de_client', false)->whereNull('lu_at')->count() : null,
        ]);
    }
}
