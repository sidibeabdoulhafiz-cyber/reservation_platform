<?php

namespace App\Support;

use App\Enums\PaiementStatus;
use App\Models\Paiement;
use App\Models\Reservation;
use App\Models\SortieArgent;
use Carbon\CarbonInterface;

/** Résumé d'une période : ce qui est entré, ce qui est sorti, ce qui reste. */
final class Comptabilite
{
    /** @return array{encaisse: int, frais: int, rembourse: int, depenses: int, parDepense: array<string, int>, benefice: int, especes: int, resultat: int, aClasser: int} */
    public static function resume(CarbonInterface $de, CarbonInterface $a): array
    {
        $payes = Paiement::where('statut', PaiementStatus::Valide->value)->whereBetween('verifie_at', [$de, $a])
            ->selectRaw("COALESCE(SUM(montant_attendu), 0) as total, COALESCE(SUM(CASE WHEN fournisseur = 'saspay' THEN montant_attendu ELSE 0 END), 0) as saspay, COALESCE(SUM(CASE WHEN fournisseur = 'saspay' THEN 1 ELSE 0 END), 0) as n")->first();
        $frais = (int) round((int) $payes->saspay * (float) config('cotatrans.frais.encaissement_taux', 3.4) / 100) + (int) $payes->n * FraisPaiement::encaissementFixe();
        // Seulement les remboursements d'un paiement compté dans les ventes.
        $rembourse = (int) Reservation::whereBetween('rembourse_at', [$de, $a])->whereHas('paiements', fn ($q) => $q->where('statut', PaiementStatus::Valide->value))->sum('montant');
        $sorties = SortieArgent::whereBetween('fait_at', [$de, $a])->whereNotNull('categorie')->get()
            ->flatMap(fn (SortieArgent $s) => $s->lignes())->groupBy('categorie')->map(fn ($l) => (int) $l->sum('montant'));
        $depenses = $sorties->only(array_keys(SortieArgent::DEPENSES));

        return [
            'encaisse' => (int) $payes->total,
            'frais' => $frais,
            'rembourse' => $rembourse,
            'depenses' => (int) $depenses->sum(),
            'parDepense' => $depenses->all(),
            'benefice' => $sorties->get('benefice', 0),
            'especes' => $sorties->get('especes', 0),
            'resultat' => (int) $payes->total - $frais - $rembourse - (int) $depenses->sum(),
            'aClasser' => SortieArgent::aClasser()->count(),
        ];
    }
}
