<?php

namespace App\Livewire\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.site')]
#[Title('Mes réservations')]
class MyReservations extends Component
{
    #[Computed]
    public function reservations(): Collection
    {
        // Les paiements de transport privé sont présentés avec leur réservation VIP (section dédiée).
        return Auth::user()->reservations()
            ->whereNotIn('type', [\App\Enums\ReservationType::Vip->value, \App\Enums\ReservationType::Groupe->value])
            ->with(['zone', 'depart.evenement', 'depart.tarifs', 'typeBillet.evenement', 'billets'])
            ->latest('id')
            ->limit(100)
            ->get();
    }

    #[Computed]
    public function aFinaliser(): Collection
    {
        return $this->reservations
            ->filter(fn (Reservation $r) => ! $r->aEncaisser() && in_array($r->statut, [ReservationStatus::APayer, ReservationStatus::EnVerification], true))
            ->values();
    }

    #[Computed]
    public function aVenir(): Collection
    {
        return $this->reservations
            ->filter(fn (Reservation $r) => $r->billetsDisponibles() && $this->dateFin($r)?->isFuture())
            ->sortBy(fn (Reservation $r) => $this->dateDepart($r))
            ->values();
    }

    /** Voyages du client lui-même (seul ou avec des proches). */
    #[Computed]
    public function mesVoyages(): Collection
    {
        return $this->aVenir->reject->pour_tiers->values();
    }

    /** Billets achetés uniquement pour d'autres : rangés à part pour ne pas encombrer ses propres voyages. */
    #[Computed]
    public function pourProches(): Collection
    {
        return $this->aVenir->filter(fn (Reservation $r) => $r->pour_tiers && ! $r->proches_masques_at)->values();
    }

    #[Computed]
    public function masquees(): Collection
    {
        return $this->aVenir->filter(fn (Reservation $r) => $r->pour_tiers && $r->proches_masques_at)->values();
    }

    public function basculer(int $id): void
    {
        $r = Auth::user()->reservations()->where('pour_tiers', true)->findOrFail($id);
        $r->forceFill(['proches_masques_at' => $r->proches_masques_at ? null : now()])->save();
        unset($this->reservations, $this->aVenir, $this->pourProches, $this->masquees);
    }

    #[Computed]
    public function historique(): Collection
    {
        return $this->reservations->diff($this->aFinaliser)->diff($this->aVenir)->values();
    }

    /** Réservations de transport privé : celles en cours d'abord, puis les plus récentes. */
    #[Computed]
    public function transportsPrives(): Collection
    {
        return \App\Models\ReservationVip::query()->where('user_id', Auth::id())
            ->with(['categorie', 'evenement'])
            ->latest('depart_at')->limit(30)->get()
            ->sortBy(fn ($v) => $v->statut->estFinal() || $v->depart_at->isPast() ? 1 : 0)
            ->values();
    }

    /** Voyages de groupe et contrats de transport régulier demandés avec ce compte. */
    #[Computed]
    public function dossiersTransport(): Collection
    {
        $groupes = \App\Models\VoyageGroupe::query()->where('user_id', Auth::id())->latest('aller_at')->limit(20)->get()
            ->map(fn ($g) => ['ico' => 'users', 'titre' => 'Voyage de groupe · '.$g->ville_depart.' → '.$g->ville_arrivee,
                'detail' => $g->aller_at->locale('fr')->translatedFormat('D j M · H\hi').' · '.$g->statut->getLabel(),
                'url' => $g->urlSuivi(), 'action' => $g->peutPayer() ? 'Payer' : 'Voir', 'cle' => 'g-'.$g->id]);
        $reguliers = \App\Models\TransportRegulier::query()->where('user_id', Auth::id())->latest('id')->limit(20)->get()
            ->map(fn ($t) => ['ico' => 'bus', 'titre' => 'Transport régulier · '.$t->etablissement,
                'detail' => $t->effectif.' personnes · '.$t->statut->getLabel(),
                'url' => $t->urlSuivi(), 'action' => 'Voir', 'cle' => 't-'.$t->id]);

        return $groupes->concat($reguliers)->values();
    }

    /** Le prochain voyage confirmé, mis en avant en haut de page. */
    #[Computed]
    public function prochain(): ?Reservation
    {
        return $this->mesVoyages->first() ?? $this->aVenir->first();
    }

    public function dateDepart(Reservation $r)
    {
        return $r->depart?->depart_at
            // Billet d'entrée d'un seul jour : ce jour-là, à l'heure de l'événement.
            ?? (($j = $r->typeBillet?->jour) ? $j->copy()->setTimeFrom($r->evenement()?->debut_at ?? $j) : $r->evenement()?->debut_at);
    }

    private function dateFin(Reservation $r)
    {
        return $r->depart?->retour_at ?? $r->evenement()?->fin_at ?? $r->evenement()?->debut_at?->copy()->addHours(12);
    }

    public function render()
    {
        return view('livewire.reservations.my-reservations');
    }
}
