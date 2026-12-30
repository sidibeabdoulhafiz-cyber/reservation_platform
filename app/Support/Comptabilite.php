<?php

namespace App\Support;

use App\Enums\PaiementStatus;
use App\Enums\StatutTransportRegulier;
use App\Models\EntreeArgent;
use App\Models\Paiement;
use App\Models\Reservation;
use App\Models\SortieArgent;
use App\Models\TransportRegulier;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Résumé d'une période : ce qui est entré, ce qui est sorti, ce qui reste. */
final class Comptabilite
{
    /** @return array{encaisse: int, entrees: int, frais: int, rembourse: int, depenses: int, parDepense: array<string, int>, benefice: int, especes: int, resultat: int, aClasser: int} */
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

        $entrees = EntreeArgent::pret() ? (int) EntreeArgent::valables()->whereBetween('recu_at', [$de, $a])->sum('montant') : 0;

        return [
            'encaisse' => (int) $payes->total,
            'entrees' => $entrees,
            'frais' => $frais,
            'rembourse' => $rembourse,
            'depenses' => (int) $depenses->sum(),
            'parDepense' => $depenses->all(),
            'benefice' => $sorties->get('benefice', 0),
            'especes' => $sorties->get('especes', 0),
            'resultat' => (int) $payes->total + $entrees - $frais - $rembourse - (int) $depenses->sum(),
            'aClasser' => SortieArgent::aClasser()->count(),
        ];
    }

    /** Services d'une réservation payée sur le site, avec les mêmes noms que les entrées notées à la main. */
    private const TYPES = ['transport' => 'Cars pour les événements', 'billet' => 'Billets d’événements', 'vip' => 'Transport privé', 'groupe' => 'Voyage de groupe'];

    /** @return Collection<string, array{encaisse: int, rembourse: int}> ce que chaque service a rapporté, du plus gros au plus petit */
    public static function parService(CarbonInterface $de, CarbonInterface $a): Collection
    {
        $lignes = collect();
        $ajouter = function (string $nom, string $sens, int $montant) use ($lignes) {
            $l = $lignes->get($nom, ['encaisse' => 0, 'rembourse' => 0]);
            $l[$sens] += $montant;
            $lignes->put($nom, $l);
        };
        Paiement::where('paiements.statut', PaiementStatus::Valide->value)->whereBetween('paiements.verifie_at', [$de, $a])->join('reservations', 'reservations.id', '=', 'paiements.reservation_id')
            ->groupBy('reservations.type')->selectRaw('reservations.type as t, SUM(paiements.montant_attendu) as m')->toBase()->get()
            ->each(fn ($l) => $ajouter(self::TYPES[$l->t] ?? 'Autre', 'encaisse', (int) $l->m));
        Reservation::whereBetween('rembourse_at', [$de, $a])->whereHas('paiements', fn ($q) => $q->where('statut', PaiementStatus::Valide->value))
            ->groupBy('type')->selectRaw('type as t, SUM(montant) as m')->toBase()->get()->each(fn ($l) => $ajouter(self::TYPES[$l->t] ?? 'Autre', 'rembourse', (int) $l->m));
        if (EntreeArgent::pret()) {
            EntreeArgent::valables()->whereBetween('recu_at', [$de, $a])->groupBy('service')->selectRaw('service as t, SUM(montant) as m')->toBase()->get()
                ->each(fn ($l) => $ajouter(EntreeArgent::SERVICES[$l->t] ?? 'Autre', 'encaisse', (int) $l->m));
        }

        return $lignes->sortByDesc('encaisse');
    }

    /** @return Collection<string, int> par où l'argent est arrivé */
    public static function parMoyen(CarbonInterface $de, CarbonInterface $a): Collection
    {
        $lignes = Paiement::where('statut', PaiementStatus::Valide->value)->whereBetween('verifie_at', [$de, $a])->groupBy('fournisseur', 'reseau')
            ->selectRaw('fournisseur, reseau, SUM(montant_attendu) as m')->get()->map(fn (Paiement $p) => [$p->moyen() ?? 'SasPay, moyen non précisé', (int) $p->m])->all();
        if (EntreeArgent::pret()) {
            $lignes = [...$lignes, ...EntreeArgent::valables()->whereBetween('recu_at', [$de, $a])->groupBy('moyen')->selectRaw('moyen, SUM(montant) as m')->toBase()->get()
                ->map(fn ($l) => [EntreeArgent::MOYENS[$l->moyen] ?? $l->moyen, (int) $l->m])->all()];
        }

        return collect($lignes)->groupBy(0)->map(fn ($l) => (int) $l->sum(1))->sortDesc();
    }

    /** Contrats en cours pendant ce mois : prix prévu, déjà reçu, reste à recevoir. */
    public static function contrats(CarbonInterface $de, CarbonInterface $a): Collection
    {
        if (! EntreeArgent::pret()) {
            return collect();
        }
        $recus = EntreeArgent::valables()->whereNotNull('transport_regulier_id')->whereBetween('recu_at', [$de, $a])->groupBy('transport_regulier_id')
            ->selectRaw('transport_regulier_id as id, SUM(montant) as m')->toBase()->pluck('m', 'id');

        return TransportRegulier::where('statut', StatutTransportRegulier::EnCours->value)->where('prix_mensuel', '>', 0)->where('date_debut', '<=', $a)
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $de))->orderBy('id')->get()
            ->map(fn (TransportRegulier $t) => ['id' => $t->id, 'nom' => $t->etablissement ?: $t->contact_nom, 'ref' => $t->ref, 'prevu' => (int) $t->prix_mensuel,
                'recu' => $r = (int) ($recus[$t->id] ?? 0), 'reste' => max(0, (int) $t->prix_mensuel - $r)]);
    }

    /** Argent qui appartient encore à des clients, toutes périodes confondues. */
    public static function aRembourser(): int
    {
        return (int) Reservation::where('remboursement_a_faire', true)->whereNull('rembourse_at')->sum('montant');
    }

    /**
     * Toutes les lignes de la période, pour le tableur : date, sens, service ou catégorie, nom, référence, moyen, entrée, sortie, note.
     * Le total des entrées moins celui des sorties donne le résultat affiché ; les retraits personnels sont marqués « hors résultat ».
     *
     * @return Collection<int, list<scalar|null>>
     */
    public static function journal(CarbonInterface $de, CarbonInterface $a): Collection
    {
        $lignes = collect();
        $j = fn ($d) => $d?->format('Y-m-d');
        Paiement::with('reservation.user')->where('statut', PaiementStatus::Valide->value)->whereBetween('verifie_at', [$de, $a])->orderBy('id')->get()
            ->each(fn (Paiement $p) => $lignes->push([$j($p->verifie_at), 'Entrée', self::TYPES[$p->reservation?->type?->value] ?? 'Autre', $p->reservation?->user?->name, $p->reservation?->ref, $p->moyen() ?? 'SasPay', (int) $p->montant_attendu, null, null]));
        if (EntreeArgent::pret()) {
            EntreeArgent::with('contrat')->valables()->whereBetween('recu_at', [$de, $a])->orderBy('id')->get()
                ->each(fn (EntreeArgent $e) => $lignes->push([$j($e->recu_at), 'Entrée', EntreeArgent::SERVICES[$e->service] ?? $e->service, $e->payeur, $e->contrat?->ref, EntreeArgent::MOYENS[$e->moyen] ?? $e->moyen, $e->montant, null, $e->note]));
        }
        Reservation::with(['user', 'paiements'])->whereBetween('rembourse_at', [$de, $a])->whereHas('paiements', fn ($q) => $q->where('statut', PaiementStatus::Valide->value))->orderBy('id')->get()
            ->each(fn (Reservation $r) => $lignes->push([$j($r->rembourse_at), 'Sortie', 'Remboursement de client', $r->user?->name, $r->ref, $r->paiementPrincipal()?->moyen(), null, (int) $r->montant, $r->rembourse_reference]));
        SortieArgent::whereBetween('fait_at', [$de, $a])->whereNotNull('categorie')->orderBy('id')->get()->each(function (SortieArgent $s) use ($lignes, $j) {
            foreach ($s->lignes() as $l) {
                $nom = SortieArgent::CATEGORIES[$l['categorie']] ?? $l['categorie'];
                if (isset(SortieArgent::DEPENSES[$l['categorie']])) {
                    $lignes->push([$j($s->fait_at), 'Sortie', $nom, null, $s->reference, SortieArgent::SOURCES[$s->source] ?? null, null, (int) $l['montant'], $l['note'] ?? null]);
                } elseif (in_array($l['categorie'], ['benefice', 'especes'], true)) {
                    $lignes->push([$j($s->fait_at), 'Hors résultat', $nom, null, $s->reference, SortieArgent::SOURCES[$s->source] ?? null, null, null, FraisPaiement::f((int) $l['montant']).(($l['note'] ?? null) ? ' : '.$l['note'] : '')]);
                }
            }
        });
        $lignes = $lignes->sortBy(0)->values();
        if ($frais = self::resume($de, $a)['frais']) {
            $lignes->push([$j($a), 'Sortie', 'Frais SasPay (estimés)', null, null, 'SasPay', null, $frais, null]);
        }

        return $lignes->push(['Total', null, null, null, null, null, (int) $lignes->sum(6), (int) $lignes->sum(7), 'Résultat : '.FraisPaiement::f((int) $lignes->sum(6) - (int) $lignes->sum(7))]);
    }
}
