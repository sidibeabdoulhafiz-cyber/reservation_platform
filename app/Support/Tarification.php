<?php

namespace App\Support;

use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Promotion;
use Illuminate\Support\Collection;

/**
 * Seule source du prix appliqué à un arrêt (tarif de départ) : prix de base, éventuellement réduit par UNE promotion.
 *
 * Règles :
 *  - le prix de base enregistré (depart_zone.prix) n'est jamais modifié ;
 *  - pas de cumul : si plusieurs promotions visent le même tarif, la priorité la plus haute l'emporte,
 *    puis, à priorité égale, celle qui donne le prix le plus bas au client, puis la plus ancienne ;
 *  - le serveur recalcule toujours au moment de réserver ; la réservation garde ensuite son prix.
 */
final class Tarification
{
    /** @var Collection<int, Promotion>|null */
    private static ?Collection $promotions = null;

    private static int $chargeeA = 0;

    /** Promotions en cours, relues au plus une fois par minute (et dès qu'une promotion change). */
    public static function promotionsEnCours(): Collection
    {
        if (self::$promotions === null || time() - self::$chargeeA > 60) {
            self::$promotions = Promotion::query()->enCours()->orderByDesc('priorite')->orderBy('id')->get();
            self::$chargeeA = time();
        }

        return self::$promotions;
    }

    public static function oublier(): void
    {
        self::$promotions = null;
    }

    /**
     * @return array{prix: int, prix_initial: int, promotion: ?Promotion}
     */
    public static function pour(DepartZone $tarif, ?Depart $depart = null, ?Collection $promotions = null): array
    {
        $base = (int) $tarif->prix;
        $depart ??= $tarif->depart;
        $promotions ??= self::promotionsEnCours();

        $resultat = ['prix' => $base, 'prix_initial' => $base, 'promotion' => null];
        if (! $depart || $promotions->isEmpty() || $base <= 0) {
            return $resultat;
        }

        $meilleure = null;
        $meilleurPrix = $base;
        foreach ($promotions as $promo) {
            if (! $promo->cible($tarif, $depart)) {
                continue;
            }
            $prix = $promo->appliquer($base);
            if ($meilleure === null
                || $promo->priorite > $meilleure->priorite
                || ($promo->priorite === $meilleure->priorite && $prix < $meilleurPrix)) {
                $meilleure = $promo;
                $meilleurPrix = $prix;
            }
        }

        if ($meilleure && $meilleurPrix < $base) {
            return ['prix' => $meilleurPrix, 'prix_initial' => $base, 'promotion' => $meilleure];
        }

        return $resultat;
    }

    /** Calcule une fois les prix de tous les arrêts d'un départ (gardés en mémoire sur chaque tarif, jamais enregistrés). */
    public static function preparer(Depart $depart): Depart
    {
        foreach ($depart->tarifs as $tarif) {
            $tarif->setRelation('depart', $depart);
            $tarif->tarifCalcule = self::pour($tarif, $depart);
        }

        return $depart;
    }
}
