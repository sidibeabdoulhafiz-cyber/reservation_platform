<?php

namespace App\Support;

use App\Enums\StatutVip;
use App\Models\CategorieVip;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\ReservationVip;
use App\Models\Setting;
use App\Models\TarifVip;
use App\Models\User;
use App\Models\Vehicule;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Règles du transport privé : réglages, calcul du tarif, disponibilité des véhicules et des chauffeurs.
 */
final class TransportVip
{
    public static function actif(): bool
    {
        return (string) Setting::get('vip_actif', '1') === '1' && CategorieVip::query()->where('actif', true)->exists();
    }

    /** Une demande au tarif connu attend-elle la validation de l'équipe avant paiement ? (oui par défaut) */
    public static function validationRequise(): bool
    {
        return (string) Setting::get('vip_validation_requise', '1') === '1';
    }

    /** Pourcentage d'acompte proposé (0 = paiement en une fois). */
    public static function acomptePct(): int
    {
        return max(0, min(90, (int) Setting::get('vip_acompte_pct', 0)));
    }

    /** Délai pour payer une fois la demande acceptée (heures). */
    public static function delaiPaiementHeures(): int
    {
        return max(1, min(168, (int) Setting::get('vip_delai_paiement_h', 24)));
    }

    /** Le solde doit être réglé au plus tard N heures avant le départ. */
    public static function soldeAvantHeures(): int
    {
        return max(0, min(168, (int) Setting::get('vip_solde_avant_h', 24)));
    }

    public static function conditions(): string
    {
        return (string) Setting::get('vip_conditions', '');
    }

    /**
     * Tarif d'une course, ou null si la catégorie est « sur devis » ou si aucun tarif ne correspond.
     * Le tarif le plus précis l'emporte : événement + commune, puis commune, puis événement, puis tarif de base.
     * Aller-retour sans prix aller-retour : deux allers simples. Mise à disposition : + heures × tarif horaire.
     */
    public static function tarif(CategorieVip $categorie, ?string $commune, ?Evenement $evenement, bool $allerRetour, ?int $heures = null): ?int
    {
        if ($categorie->mode_tarif === 'devis') {
            return null;
        }

        $commune = \App\Models\Promotion::normaliser($commune);
        $candidats = $categorie->tarifs()->get()->filter(function (TarifVip $t) use ($commune, $evenement) {
            $okCommune = blank($t->commune) || \App\Models\Promotion::normaliser($t->commune) === $commune;
            $okEvenement = ! $t->evenement_id || ($evenement && (int) $t->evenement_id === (int) $evenement->id);

            return $okCommune && $okEvenement;
        })->sortByDesc(fn (TarifVip $t) => (filled($t->commune) ? 2 : 0) + ($t->evenement_id ? 1 : 0) + ((filled($t->commune) && $t->evenement_id) ? 4 : 0));

        $base = null;
        foreach ([...$candidats->map(fn (TarifVip $t) => [$t->aller_simple, $t->aller_retour])->all(), [$categorie->tarif_aller_simple, $categorie->tarif_aller_retour]] as [$as, $ar]) {
            $prix = $allerRetour ? ($ar ?: ($as ? $as * 2 : null)) : $as;
            if ($prix) {
                $base = (int) $prix;
                break;
            }
        }
        if ($base === null) {
            return null;
        }

        return $base + (($heures && $categorie->tarif_heure) ? $heures * (int) $categorie->tarif_heure : 0);
    }

    /** Créneaux des départs collectifs qui utilisent ce véhicule ou ce chauffeur (de 1 h avant au retour + 1 h). */
    private static function departsQuiChevauchent(string $colonne, int $id, CarbonInterface $debut, CarbonInterface $fin): Collection
    {
        return Depart::query()->where($colonne, $id)->where('statut', '!=', 'annule')
            ->where('depart_at', '<', $fin->copy()->addHour())
            ->get()
            ->filter(fn (Depart $d) => ($d->retour_at ?? $d->depart_at->copy()->addHours(6))->copy()->addHour()->gt($debut)
                && $d->depart_at->copy()->subHour()->lt($fin));
    }

    private static function vipQuiChevauchent(string $colonne, int $id, CarbonInterface $debut, CarbonInterface $fin, ?int $ignorer): Collection
    {
        return ReservationVip::query()->where($colonne, $id)
            ->whereIn('statut', [StatutVip::AttentePaiement->value, StatutVip::Confirmee->value, StatutVip::VehiculeAffecte->value])
            ->when($ignorer, fn ($q) => $q->whereKeyNot($ignorer))
            ->where('depart_at', '<', $fin->copy()->addDay())
            ->get()
            ->filter(fn (ReservationVip $v) => $v->debutOccupation()->lt($fin) && $v->finOccupation()->gt($debut));
    }

    /** Voyages de groupe (non terminés ni annulés) où ce véhicule ou ce chauffeur est affecté et qui chevauchent le créneau. */
    private static function groupesQuiChevauchent(string $colonne, int $id, CarbonInterface $debut, CarbonInterface $fin, ?int $ignorer): Collection
    {
        return \App\Models\VoyageGroupe::query()
            ->whereIn('statut', \App\Enums\StatutVoyageGroupe::occupants())
            ->whereHas('affectations', fn ($query) => $query->where($colonne, $id))
            ->when($ignorer, fn ($query) => $query->whereKeyNot($ignorer))
            ->where('aller_at', '<', $fin->copy()->addMinutes(30))
            ->where('aller_at', '>', $debut->copy()->subDays(30))
            ->get()
            ->filter(fn ($g) => $g->debutOccupation()->lt($fin) && $g->finOccupation()->gt($debut))
            ->values();
    }

    /** Ce qui empêche d'affecter ce véhicule sur ce créneau (liste vide = libre). */
    public static function conflitsVehicule(Vehicule $vehicule, CarbonInterface $debut, CarbonInterface $fin, ?int $ignorerVip = null, ?int $ignorerGroupe = null): array
    {
        return [
            ...self::groupesQuiChevauchent('vehicule_id', $vehicule->id, $debut, $fin, $ignorerGroupe)
                ->map(fn ($g) => 'déjà pris par le voyage de groupe '.$g->ref.' ('.$g->aller_at->format('d/m H:i').')')->all(),
            ...self::vipQuiChevauchent('vehicule_id', $vehicule->id, $debut, $fin, $ignorerVip)
                ->map(fn ($v) => 'déjà pris par la course privée '.$v->ref.' ('.$v->depart_at->format('d/m H:i').')')->all(),
            ...self::departsQuiChevauchent('vehicule_id', $vehicule->id, $debut, $fin)
                ->map(fn ($d) => 'déjà sur le départ '.$d->nom.' ('.$d->depart_at->format('d/m H:i').')')->all(),
        ];
    }

    public static function conflitsConducteur(User $conducteur, CarbonInterface $debut, CarbonInterface $fin, ?int $ignorerVip = null, ?int $ignorerGroupe = null): array
    {
        return [
            ...self::groupesQuiChevauchent('conducteur_id', $conducteur->id, $debut, $fin, $ignorerGroupe)
                ->map(fn ($g) => 'conduit déjà le voyage de groupe '.$g->ref.' ('.$g->aller_at->format('d/m H:i').')')->all(),
            ...self::vipQuiChevauchent('conducteur_id', $conducteur->id, $debut, $fin, $ignorerVip)
                ->map(fn ($v) => 'conduit déjà la course privée '.$v->ref.' ('.$v->depart_at->format('d/m H:i').')')->all(),
            ...self::departsQuiChevauchent('conducteur_id', $conducteur->id, $debut, $fin)
                ->map(fn ($d) => 'conduit déjà le départ '.$d->nom.' ('.$d->depart_at->format('d/m H:i').')')->all(),
        ];
    }

    /** Véhicules actifs de la catégorie, assez grands et libres sur le créneau. */
    public static function vehiculesDisponibles(CategorieVip $categorie, CarbonInterface $debut, CarbonInterface $fin, int $personnes = 1, ?int $ignorerVip = null): Collection
    {
        return Vehicule::query()->where('categorie_vip_id', $categorie->id)->where('actif', true)->where('capacite', '>=', $personnes)
            ->get()
            ->filter(fn (Vehicule $v) => self::conflitsVehicule($v, $debut, $fin, $ignorerVip) === [])
            ->values();
    }
}
