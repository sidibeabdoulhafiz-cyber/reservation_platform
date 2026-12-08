<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Campagne de réduction sur les tarifs de transport. Elle ne modifie jamais un prix enregistré :
 * le prix promotionnel est calculé à la volée (App\Support\Tarification) à partir du prix de base de l'arrêt.
 */
class Promotion extends Model
{
    public const TYPES = ['montant' => 'Montant fixe (FCFA)', 'pourcentage' => 'Pourcentage (%)'];

    public const PORTEES = ['itineraire' => 'Itinéraires', 'commune' => 'Communes', 'arrets' => 'Arrêts précis'];

    public const STATUTS = [
        'brouillon' => 'Brouillon',
        'programmee' => 'Programmée',
        'active' => 'Active',
        'expiree' => 'Expirée',
        'desactivee' => 'Désactivée',
    ];

    /** Un tarif promotionnel ne descend jamais sous ce montant (jamais nul ni négatif). */
    public const PRIX_PLANCHER = 100;

    /** Pourcentage maximal autorisé. */
    public const POURCENTAGE_MAX = 90;

    protected $fillable = [
        'nom', 'description', 'type_reduction', 'valeur', 'portee', 'itineraire_ids', 'communes', 'zone_ids',
        'evenement_id', 'debut_at', 'fin_at', 'etat', 'priorite', 'cree_par',
    ];

    protected function casts(): array
    {
        return [
            'valeur' => 'integer',
            'priorite' => 'integer',
            'itineraire_ids' => 'array',
            'communes' => 'array',
            'zone_ids' => 'array',
            'debut_at' => 'datetime',
            'fin_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\Tarification::oublier());
        static::deleted(fn () => \App\Support\Tarification::oublier());
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** Publiées et dans leur période : celles qui changent les prix maintenant. */
    public function scopeEnCours(Builder $q): Builder
    {
        return $q->where('etat', 'publiee')->where('debut_at', '<=', now())->where('fin_at', '>', now());
    }

    public function statut(): string
    {
        return match (true) {
            $this->etat === 'brouillon' => 'brouillon',
            $this->etat === 'desactivee' => 'desactivee',
            $this->fin_at?->lte(now()) => 'expiree',
            $this->debut_at?->gt(now()) => 'programmee',
            default => 'active',
        };
    }

    public function statutLibelle(): string
    {
        return self::STATUTS[$this->statut()];
    }

    /** « −500 F » ou « −10 % ». */
    public function libelleReduction(): string
    {
        return $this->type_reduction === 'pourcentage'
            ? '−'.$this->valeur.' %'
            : '−'.number_format($this->valeur, 0, ',', ' ').' F';
    }

    /**
     * Prix après réduction. Arrondi : un pourcentage est arrondi à la dizaine de francs INFÉRIEURE (en faveur du client,
     * pas de centimes en FCFA) ; un montant fixe est soustrait tel quel. Jamais sous PRIX_PLANCHER.
     */
    public function appliquer(int $prix): int
    {
        if ($prix <= 0) {
            return $prix;
        }
        $nouveau = $this->type_reduction === 'pourcentage'
            ? (int) (floor($prix * (100 - min($this->valeur, self::POURCENTAGE_MAX)) / 100 / 10) * 10)
            : $prix - $this->valeur;

        return min($prix, max(self::PRIX_PLANCHER, $nouveau));
    }

    /** Ce tarif (arrêt d'un départ) est-il visé par la promotion ? Le départ doit avoir son événement et ses tarifs. */
    public function cible(DepartZone $tarif, Depart $depart): bool
    {
        if ($this->evenement_id && (int) $depart->evenement_id !== (int) $this->evenement_id) {
            return false;
        }

        return match ($this->portee) {
            'itineraire' => in_array((int) $depart->itineraire_id, array_map('intval', $this->itineraire_ids ?? []), true),
            'commune' => in_array(self::normaliser($depart->nom), array_map([self::class, 'normaliser'], $this->communes ?? []), true)
                || ($depart->itineraire && in_array(self::normaliser((string) $depart->itineraire->commune_depart), array_map([self::class, 'normaliser'], $this->communes ?? []), true)),
            'arrets' => in_array((int) $tarif->zone_id, array_map('intval', $this->zone_ids ?? []), true),
            default => false,
        };
    }

    public static function normaliser(?string $texte): string
    {
        return Str::lower(Str::ascii(trim((string) $texte)));
    }

    /**
     * Promotions à annoncer sur l'accueil : en cours, ou publiées et qui commencent dans les 7 jours.
     * Pour chacune, les événements publics à venir qu'elle touche et leur meilleur prix (avant / après).
     *
     * @return \Illuminate\Support\Collection<int, array{promotion: self, en_cours: bool, evenements: \Illuminate\Support\Collection}>
     */
    public static function aAnnoncer(int $max = 2): \Illuminate\Support\Collection
    {
        $promos = static::query()->where('etat', 'publiee')->where('fin_at', '>', now())
            ->where('debut_at', '<=', now()->addDays(7))
            ->orderByRaw('CASE WHEN debut_at <= ? THEN 0 ELSE 1 END', [now()])
            ->orderByDesc('priorite')->orderBy('debut_at')->get();
        if ($promos->isEmpty()) {
            return collect();
        }

        $evenements = Evenement::visibles()
            ->where(fn ($w) => $w->whereNull('fin_at')->where('debut_at', '>=', now()->subHours(6))->orWhere('fin_at', '>=', now()))
            ->with(['departs' => fn ($d) => $d->ouverts()->where('depart_at', '>', now())
                ->with(['itineraire', 'tarifs' => fn ($t) => $t->where('actif', true)])])
            ->ordreSite()->get();

        return $promos->map(function (self $promo) use ($evenements) {
            $touches = $evenements->map(function (Evenement $e) use ($promo) {
                $meilleur = null;
                foreach ($e->departs as $d) {
                    foreach ($d->tarifs as $t) {
                        if ((int) $t->prix > 0 && $promo->cible($t, $d)) {
                            $apres = $promo->appliquer((int) $t->prix);
                            if ($apres < (int) $t->prix && ($meilleur === null || $apres < $meilleur['apres'])) {
                                $meilleur = ['avant' => (int) $t->prix, 'apres' => $apres];
                            }
                        }
                    }
                }

                return $meilleur ? ['evenement' => $e] + $meilleur : null;
            })->filter()->values();

            return $touches->isEmpty() ? null : [
                'promotion' => $promo,
                'en_cours' => $promo->debut_at->lte(now()),
                'evenements' => $touches,
            ];
        })->filter()->take($max)->values();
    }

    /** Communes connues : celles des départs et des itinéraires (pour le choix de la cible). */
    public static function communesConnues(): array
    {
        return collect()
            ->merge(Depart::query()->whereNotNull('commune_depart')->distinct()->pluck('commune_depart'))
            ->merge(Itineraire::query()->whereNotNull('commune_depart')->distinct()->pluck('commune_depart'))
            ->map(fn ($c) => trim((string) $c))->filter()
            ->unique(fn ($c) => self::normaliser($c))
            ->sort()->values()->mapWithKeys(fn ($c) => [$c => $c])->all();
    }
}
