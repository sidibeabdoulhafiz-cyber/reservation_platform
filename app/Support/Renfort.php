<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Reservation;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Véhicules supplémentaires : une commande plus grande que les places restantes n'est pas refusée.
 * Tout le groupe attend un autre véhicule (il voyage ensemble) ; le premier véhicule n'est jamais surchargé.
 */
final class Renfort
{
    public static function actif(): bool
    {
        return (string) Setting::get('renfort_actif', '1') === '1';
    }

    /** Heures minimum avant le départ : en dessous, l'équipe n'a plus le temps de trouver un véhicule. */
    public static function heuresMin(): int
    {
        return max(0, (int) Setting::get('renfort_heures_min', 24));
    }

    public static function possible(Depart $d): bool
    {
        return self::actif() && $d->statut === 'ouvert' && $d->depart_at->gt(now()->addHours(self::heuresMin()));
    }

    /** Un autre véhicule du même départ a déjà la place pour ce groupe, au même arrêt et au même prix. */
    public static function autreVehicule(Depart $d, int $zoneId, int $prix, int $quantite): ?Depart
    {
        return Depart::query()->with(['evenement', 'itineraire'])->whereIn('id', self::famille($d->id))->whereKeyNot($d->id)
            ->where('statut', 'ouvert')->where('depart_at', $d->depart_at)
            ->orderBy('id')->lockForUpdate()->get()
            ->first(function (Depart $a) use ($zoneId, $prix, $quantite) {
                $tarif = DepartZone::where('depart_id', $a->id)->where('zone_id', $zoneId)->where('actif', true)->first();

                return $tarif && $a->placesRestantes() >= $quantite && Tarification::pour($tarif, $a)['prix'] === $prix;
            });
    }

    /** @return list<int> le départ d'origine et ses véhicules supplémentaires */
    public static function famille(int $departId): array
    {
        $racine = (int) (Depart::whereKey($departId)->value('renfort_de_id') ?: $departId);

        return [$racine, ...Depart::where('renfort_de_id', $racine)->pluck('id')->all()];
    }

    /** Réservations encore actives qui attendent un véhicule. */
    public static function enAttente(): Builder
    {
        return Reservation::query()->whereNotNull('renfort_at')->whereIn('statut', [
            ReservationStatus::APayer->value, ReservationStatus::EnVerification->value, ReservationStatus::Payee->value,
        ]);
    }

    /**
     * Départs à venir où il faut un véhicule de plus : des clients attendent, ou le véhicule est complet
     * et aucun autre véhicule du même départ n'a de place.
     *
     * @return Collection<int, array{depart: Depart, urgent: bool, attente: int, payees: int, montant: int, enCours: int}>
     */
    public static function aPrevoir(): Collection
    {
        $attente = self::enAttente()->get()->groupBy('depart_id');
        $departs = Depart::query()->with(['evenement', 'vehicule', 'tarifs.zone'])->where('statut', '!=', 'annule')->where('depart_at', '>', now())
            ->where(fn ($q) => $q->whereIn('id', $attente->keys())->orWhere(fn ($w) => $w->where('statut', 'ouvert')->whereColumn('places_reservees', '>=', 'places_total')))
            ->orderBy('depart_at')->get();

        return $departs->map(function (Depart $d) use ($attente) {
            $r = $attente->get($d->id, collect());
            $payees = $r->where('statut', ReservationStatus::Payee);

            return [
                'depart' => $d,
                'urgent' => $r->isNotEmpty(),
                'attente' => (int) $r->sum('quantite'),
                'payees' => (int) $payees->sum('quantite'),
                'montant' => (int) $payees->sum('montant'),
                'enCours' => (int) $r->sum('quantite') - (int) $payees->sum('quantite'),
            ];
        })->filter(fn (array $l) => $l['urgent'] || ! Depart::whereIn('id', self::famille($l['depart']->id))->where('statut', 'ouvert')
            ->where('depart_at', $l['depart']->depart_at)->whereColumn('places_reservees', '<', 'places_total')->exists())
            ->sortByDesc('urgent')->values();
    }
}
