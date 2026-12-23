<?php

namespace App\Support;

/**
 * Estimation des frais Mobile Money (Wave, Orange, MTN, Moov) pour aider l'administrateur à fixer ses prix.
 * Mode « frais déduits » : le client paie exactement le prix affiché, les frais sont retirés de ce que CotaTrans reçoit.
 *
 * Deux frais (taux dans config/cotatrans.php → frais) :
 *  - encaissement, sur chaque paiement : 3,4 % + 100 F fixes (une fois par paiement, même pour plusieurs places) ;
 *  - retrait vers Wave / Mobile Money : 3,2 % + 100 F fixes, payés UNE fois par retrait groupé.
 * Le calcul se place dans le cas le moins favorable : un paiement d'une seule place.
 *
 * Ce ne sont que des estimations affichées : aucun paiement n'en dépend.
 */
final class FraisPaiement
{
    public static function encaissement(int $prix): int
    {
        if ($prix <= 0) {
            return 0;
        }

        return (int) round($prix * (float) config('cotatrans.frais.encaissement_taux', 3.4) / 100) + self::encaissementFixe();
    }

    public static function encaissementFixe(): int
    {
        return (int) config('cotatrans.frais.encaissement_fixe', 100);
    }

    /** Part proportionnelle du retrait (les 100 F fixes sont comptés à part : une fois par retrait). */
    public static function retrait(int $prix): int
    {
        return (int) round($prix * (float) config('cotatrans.frais.retrait_taux', 3.2) / 100);
    }

    public static function retraitFixe(): int
    {
        return (int) config('cotatrans.frais.retrait_fixe', 100);
    }

    /** Ce qui reste à CotaTrans sur un billet vendu à ce prix (hors 100 F fixes du retrait groupé). */
    public static function net(int $prix): int
    {
        return $prix - self::encaissement($prix) - self::retrait($prix);
    }

    /** Plus petit prix affiché qui laisse au moins ce montant net à CotaTrans. */
    public static function prixPourNet(int $net): int
    {
        if ($net <= 0) {
            return 0;
        }
        $part = 1 - ((float) config('cotatrans.frais.encaissement_taux', 3.4) + (float) config('cotatrans.frais.retrait_taux', 3.2)) / 100;
        $prix = max($net, (int) floor(($net + self::encaissementFixe()) / $part) - 2);
        while (self::net($prix) < $net) {
            $prix++;
        }

        return $prix;
    }

    /**
     * Prix ronds proposés pour toucher au moins $net : à la centaine supérieure, puis un palier plus rond
     * (500 F sous 5 000 F, 1 000 F au-delà). Le client voit un prix net et clair, sans ligne « frais ».
     *
     * @return array<int, array{prix: int, net: int, libelle: string}>
     */
    public static function suggestions(int $net): array
    {
        $exact = self::prixPourNet($net);
        if ($exact <= 0) {
            return [];
        }
        $centaine = (int) (ceil($exact / 100) * 100);
        $pas = $exact < 5000 ? 500 : 1000;
        $palier = (int) (ceil($exact / $pas) * $pas);

        $s = [['prix' => $centaine, 'net' => self::net($centaine), 'libelle' => 'Arrondi à la centaine']];
        if ($palier !== $centaine) {
            $s[] = ['prix' => $palier, 'net' => self::net($palier), 'libelle' => 'Prix rond ('.number_format($pas, 0, ',', ' ').' F)'];
        }

        return $s;
    }

    public static function f(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' F';
    }
}
