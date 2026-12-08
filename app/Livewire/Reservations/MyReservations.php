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
            ->where('type', '!=', \App\Enums\ReservationType::Vip->value)
            ->with(['zone', 'depart.evenement', 'depart.tarifs', 'typeBillet.evenement', 'billets'])
            ->latest('id')
            ->limit(100)
            ->get();
    }

    #[Computed]
    public function aFinaliser(): Collection
    {
        return $this->reservations
            ->filter(fn (Reservation $r) => in_array($r->statut, [ReservationStatus::APayer, ReservationStatus::EnVerification], true))
            ->values();
    }

    #[Computed]
    public function aVenir(): Collection
    {
        return $this->reservations
            ->filter(fn (Reservation $r) => $r->statut === ReservationStatus::Payee && $this->dateFin($r)?->isFuture())
            ->sortBy(fn (Reservation $r) => $this->dateDepart($r))
            ->values();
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

    /** Le prochain voyage confirmé, mis en avant en haut de page. */
    #[Computed]
    public function prochain(): ?Reservation
    {
        return $this->aVenir->first();
    }

    public function dateDepart(Reservation $r)
    {
        return $r->depart?->depart_at ?? $r->evenement()?->debut_at;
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
