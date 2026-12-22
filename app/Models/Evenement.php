<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Evenement extends Model
{
    protected $fillable = [
        'titre', 'accroche', 'categorie', 'slug', 'description', 'lieu', 'ville',
        'debut_at', 'fin_at', 'image_path', 'lien_whatsapp', 'statut', 'a_la_une', 'position_une',
        'visibilite', 'lien_actif', 'lien_expire_at', 'code_acces', 'jours',
    ];

    /** Le jeton du lien privé et le code d'accès ne sortent jamais dans un tableau ou du JSON. */
    protected $hidden = ['jeton_acces', 'code_acces'];

    protected function casts(): array
    {
        return [
            'debut_at' => 'datetime',
            'fin_at' => 'datetime',
            'a_la_une' => 'boolean',
            'position_une' => 'integer',
            'lien_actif' => 'boolean',
            'lien_expire_at' => 'datetime',
            'code_acces' => 'encrypted',
            'jours' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Un événement privé a toujours un jeton d'accès (créé au passage en privé, gardé si on repasse en public).
        static::saving(function (Evenement $e) {
            if ($e->visibilite === 'prive' && blank($e->jeton_acces)) {
                $e->jeton_acces = self::nouveauJeton();
            }
        });
    }

    /** 32 caractères aléatoires (environ 190 bits) : impossible à deviner. */
    public static function nouveauJeton(): string
    {
        do {
            $jeton = \Illuminate\Support\Str::random(32);
        } while (self::where('jeton_acces', $jeton)->exists());

        return $jeton;
    }

    public function estPrive(): bool
    {
        return $this->visibilite === 'prive';
    }

    /** Le lien privé fonctionne : activé, non expiré, événement publié. */
    public function lienValide(): bool
    {
        return $this->estPrive() && $this->statut === 'publie' && $this->lien_actif && filled($this->jeton_acces)
            && (! $this->lien_expire_at || $this->lien_expire_at->isFuture());
    }

    public function exigeCode(): bool
    {
        return $this->estPrive() && filled($this->code_acces);
    }

    /** Adresse de la page de réservation : publique, ou lien privé pour un événement privé. */
    public function urlPublique(): string
    {
        return $this->estPrive() && filled($this->jeton_acces)
            ? route('evenements.acces', $this->jeton_acces)
            : route('evenements.show', $this);
    }

    /** Ce visiteur a ouvert le lien privé (et donné le code s'il y en a un) pendant sa session. */
    public function accesAccorde(): bool
    {
        return ! $this->estPrive() || (in_array($this->id, (array) session('acces_prive', []), true) && $this->lienValide());
    }

    public function accorderAcces(): void
    {
        session(['acces_prive' => array_values(array_unique([...(array) session('acces_prive', []), $this->id]))]);
    }

    public function regenererLien(): void
    {
        $this->forceFill(['jeton_acces' => self::nouveauJeton(), 'lien_actif' => true])->save();
    }

    /**
     * Ordre du site : d'abord les événements « À la une » (position 1, 2, 3…, puis les plus récents), ensuite les autres
     * selon le réglage « Tri des événements » : date de création (par défaut, le plus récent en haut) ou date de l'événement.
     */
    public function scopeOrdreSite(Builder $query): Builder
    {
        $query->orderByDesc('a_la_une')
            ->orderByRaw('CASE WHEN a_la_une = 1 AND position_une IS NOT NULL THEN position_une ELSE 65535 END');

        return Setting::get('tri_evenements', 'creation') === 'date'
            ? $query->orderBy('debut_at')->orderByDesc('id')
            : $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function diapositives(): HasMany
    {
        return $this->hasMany(Diapositive::class);
    }

    /** Catégories proposées dans le filtre du site (clé => libellé). */
    public const CATEGORIES = [
        'concert' => 'Concerts',
        'festival' => 'Festivals',
        'match' => 'Matchs',
        'sortie' => 'Sorties',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublies(Builder $query): Builder
    {
        return $query->where('statut', 'publie');
    }

    /** Publiés ET publics : tout ce qui apparaît sur le site (liste, recherche, carrousel, plan du site). */
    public function scopeVisibles(Builder $query): Builder
    {
        return $query->where('statut', 'publie')->where('visibilite', 'public');
    }

    public function departs(): HasMany
    {
        return $this->hasMany(Depart::class);
    }

    public function typesBillets(): HasMany
    {
        return $this->hasMany(TypeBillet::class);
    }

    /** URL publique de l'affiche, ou null si aucune image. */
    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }

        return Storage::disk('public')->url($this->image_path);
    }

    /** Dégradé de secours, stable par événement, quand il n'y a pas d'affiche. */
    public function couleurSecours(): string
    {
        $palettes = [
            ['#0b3d2e', '#e8590c'],
            ['#1d2b64', '#f8b500'],
            ['#3a0d3f', '#ff6f61'],
            ['#06402b', '#2ec4b6'],
            ['#2d1b0e', '#f77f00'],
        ];
        [$a, $b] = $palettes[$this->id % count($palettes)];

        return "linear-gradient(135deg, {$a} 0%, {$b} 100%)";
    }

    /** Prix le plus bas disponible (transport ou billet), pour « à partir de ». */
    public function prixMin(): ?int
    {
        $transport = $this->relationLoaded('departs')
            ? $this->departs->flatMap(fn (Depart $d) => $d->tarifs->each(fn (DepartZone $t) => $t->setRelation('depart', $d)))
                ->where('actif', true)->map->prixApplique()->min()
            : null;

        $billet = $this->relationLoaded('typesBillets')
            ? $this->typesBillets->filter->enVente()->min('prix')
            : null;

        $min = collect([$transport, $billet])->filter(fn ($v) => $v !== null)->min();

        return $min === null ? null : (int) $min;
    }

    /** Meilleure réduction en cours sur un de ses arrêts (badge « Promo » de la carte), ou null. */
    public function promotionVisible(): ?Promotion
    {
        if (! $this->relationLoaded('departs')) {
            return null;
        }

        return $this->departs->flatMap(fn (Depart $d) => $d->tarifs->each(fn (DepartZone $t) => $t->setRelation('depart', $d)))
            ->where('actif', true)
            ->map->promotionAppliquee()->filter()->first();
    }

    public function dateCourte(): string
    {
        if ($this->surPlusieursJours()) {
            $j = $this->joursListe();

            return $j->first()->locale('fr')->translatedFormat('D j').' – '.$j->last()->locale('fr')->translatedFormat('D j M').' · '.$j->count().' jours';
        }

        return $this->debut_at->locale('fr')->translatedFormat('D j M · H\hi');
    }

    /**
     * Les jours de l'événement, triés (dates à minuit). Sans jours renseignés : le seul jour du début.
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Carbon>
     */
    public function joursListe(): \Illuminate\Support\Collection
    {
        $jours = collect($this->jours ?? [])->filter()
            ->map(fn ($d) => \Illuminate\Support\Carbon::parse(is_array($d) ? ($d['date'] ?? null) : $d)->startOfDay());
        // Le jour du début compte toujours : ajouter seulement « 26 déc. » à un concert qui commence le 25 donne bien 2 jours.
        if ($this->debut_at) {
            $jours->push($this->debut_at->copy()->startOfDay());
        }

        return $jours->unique(fn ($d) => $d->toDateString())->sortBy(fn ($d) => $d->timestamp)->values();
    }

    public function surPlusieursJours(): bool
    {
        return $this->joursListe()->count() > 1;
    }

    /** Jour de l'événement choisi par le client : celui que dessert son car, ou celui de son billet d'entrée. Null pour un pass de plusieurs jours. */
    public static function jourChoisi(?Depart $depart, ?TypeBillet $type = null): ?\Illuminate\Support\Carbon
    {
        if ($depart) {
            return $depart->evenement
                ? \Illuminate\Support\Carbon::parse(\App\Actions\Departs\CopierDepartsVersJour::jourDuDepart($depart->evenement, $depart))
                : $depart->depart_at->copy()->startOfDay();
        }
        $jours = $type?->joursValides();

        return $jours?->count() === 1 ? $jours->first()->copy() : null;
    }

    /** Date à écrire sur un billet : « vendredi 25 décembre à 18h00 » ; sur plusieurs jours, le jour choisi, ou « Pass 2 jours : 25 déc., 26 déc. ». */
    public static function dateChoisie(?Depart $depart, ?TypeBillet $type = null, string $format = 'l j F'): ?string
    {
        $evt = $depart?->evenement ?? $type?->evenement;
        if (! $evt) {
            return null;
        }
        if (! $evt->surPlusieursJours()) {
            return $evt->debut_at?->locale('fr')->translatedFormat($format.' à H\hi');
        }
        if ($jour = self::jourChoisi($depart, $type)) {
            return $jour->locale('fr')->translatedFormat($format);
        }
        $jours = $evt->joursListe();

        return 'Pass '.$jours->count().' jours : '.$jours->map(fn ($j) => $j->locale('fr')->translatedFormat('j M'))->implode(', ');
    }

    /** « jeu. 25 déc. » */
    public static function libelleJour(\DateTimeInterface|string $jour): string
    {
        return \Illuminate\Support\Carbon::parse($jour)->locale('fr')->translatedFormat('D j M');
    }

    /** Fini : heure de fin passée, ou 4 h après le début si la fin n'est pas connue. */
    public function estTermine(): bool
    {
        return $this->statut === 'termine' || ($this->fin_at ?? $this->debut_at->copy()->addHours(4))->isPast();
    }
}
