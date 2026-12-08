<?php

namespace App\Filament\Pages;

use App\Enums\StatutVip;
use App\Models\Depart;
use App\Models\ReservationVip;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Calendrier de la semaine : courses privées (et départs en car qui mobilisent des véhicules), par jour. */
class PlanningVip extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Planning VIP';

    protected static ?string $title = 'Planning du transport privé';

    protected static string|\UnitEnum|null $navigationGroup = 'Transport VIP';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.planning-vip';

    #[Url]
    public string $semaine = '';

    public function mount(): void
    {
        $this->semaine = $this->semaine ?: now()->startOfWeek()->format('Y-m-d');
    }

    public function debut(): Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $this->semaine)->startOfWeek()->startOfDay();
        } catch (\Throwable) {
            return now()->startOfWeek();
        }
    }

    public function decaler(int $semaines): void
    {
        $this->semaine = $this->debut()->addWeeks($semaines)->format('Y-m-d');
    }

    public function aujourdhui(): void
    {
        $this->semaine = now()->startOfWeek()->format('Y-m-d');
    }

    /** @return Collection<string, array{vip: Collection, departs: Collection}> jours de la semaine */
    public function jours(): Collection
    {
        $debut = $this->debut();
        $fin = $debut->copy()->addDays(7);
        $vip = ReservationVip::query()->with(['categorie', 'vehicule', 'conducteur', 'evenement'])
            ->where('statut', '!=', StatutVip::Annulee->value)
            ->whereBetween('depart_at', [$debut, $fin])->orderBy('depart_at')->get();
        $departs = Depart::query()->with(['vehicule', 'conducteur', 'evenement'])->whereNotNull('vehicule_id')
            ->where('statut', '!=', 'annule')->whereBetween('depart_at', [$debut, $fin])->orderBy('depart_at')->get();

        return collect(range(0, 6))->mapWithKeys(function (int $i) use ($debut, $vip, $departs) {
            $jour = $debut->copy()->addDays($i);

            return [$jour->format('Y-m-d') => [
                'date' => $jour,
                'vip' => $vip->filter(fn ($v) => $v->depart_at->isSameDay($jour))->values(),
                'departs' => $departs->filter(fn ($d) => $d->depart_at->isSameDay($jour))->values(),
            ]];
        });
    }
}
