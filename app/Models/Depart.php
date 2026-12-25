<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Depart extends Model
{
    protected $fillable = [
        'evenement_id', 'itineraire_id', 'vehicule_id', 'depart_at', 'retour_at',
        'places_total', 'places_reservees', 'max_par_commande', 'statut', 'seuil_evalue_at', 'annule_at', 'conducteur_id', 'parti_at', 'arrive_at', 'commune_depart', 'controleur_id', 'controleur2_id', 'renfort_de_id', 'retour_apres_min',
    ];

    /** Choix du retour dans les formulaires. 0 = heure précise. */
    public const RETOURS = [30 => '30 minutes après la fin', 60 => '1 heure après la fin', 0 => 'À une heure précise'];

    protected static function booted(): void
    {
        // « Après la fin » remplace l'heure précise : jamais les deux en même temps.
        static::saving(function (Depart $d) {
            $d->retour_apres_min = $d->retour_apres_min ?: null;
            if ($d->retour_apres_min) {
                $d->retour_at = null;
            }
            // Un seul contrôleur : toujours à la première place. Jamais deux fois la même personne.
            if ($d->controleur2_id && (! $d->controleur_id || (int) $d->controleur_id === (int) $d->controleur2_id)) {
                $d->controleur_id = $d->controleur2_id;
                $d->controleur2_id = null;
            }
        });
        // Changement d'horaire d'un départ : on prévient les passagers qui ont payé.
        static::updated(function (Depart $d) {
            if ($d->wasChanged('depart_at') && $d->statut === 'ouvert' && $d->depart_at?->isFuture()) {
                $d->prevenirPassagers('Horaire de départ modifié', 'l’heure de départ a changé : le nouvel horaire est le '.$d->depart_at->translatedFormat('l j F à H\hi').'.');
            }
            // Véhicule plus grand : les groupes en attente y montent s'ils tiennent.
            if ($d->wasChanged('places_total') && $d->placesRestantes() > 0) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Actions\Departs\GererRenfort::class)->absorber($d->id));
            }
        });
    }

    /**
     * Nom propre du départ : la commune où le véhicule fait son premier ramassage (ex. « Yopougon »).
     * Saisi par l'administrateur, sinon déduit du premier arrêt de l'itinéraire.
     */
    public function getNomAttribute(): string
    {
        if (filled($this->commune_depart)) {
            return (string) $this->commune_depart;
        }
        $premier = $this->relationLoaded('tarifs') ? $this->tarifs->first() : $this->tarifs()->with('zone')->first();

        return $premier?->zone?->nom ?? 'Départ n°'.$this->id;
    }

    /** « 30 minutes après la fin du concert » ou « samedi 26 décembre · 23h00 ». Null si rien n'est indiqué. */
    public function retourTexte(string $format = 'l j F · H\hi'): ?string
    {
        if ($this->retour_apres_min) {
            $duree = $this->retour_apres_min === 60 ? '1 heure' : $this->retour_apres_min.' minutes';
            $concert = str_contains(mb_strtolower($this->evenement?->categorie.' '.$this->evenement?->titre), 'concert');

            return $duree.' après la fin '.($concert ? 'du concert' : 'de l’événement');
        }

        return $this->retour_at?->locale('fr')->translatedFormat($format);
    }

    /** Le véhicule est en route : position partageable aux passagers. */
    public function enRoute(): bool
    {
        return $this->parti_at !== null && $this->arrive_at === null && $this->statut !== 'annule';
    }

    /** Dernière position connue, seulement si récente (moins de 10 minutes) et pendant le trajet. */
    public function positionRecente(): ?array
    {
        if (! $this->enRoute() || $this->pos_lat === null || ! $this->pos_at || $this->pos_at->lt(now()->subMinutes(10))) {
            return null;
        }

        return ['lat' => (float) $this->pos_lat, 'lng' => (float) $this->pos_lng, 'at' => $this->pos_at->toIso8601String()];
    }

    public function prevenirPassagers(string $titre, string $texte, ?int $zoneId = null): void
    {
        Reservation::with('user')->where('depart_id', $this->id)->attendues()
            ->when($zoneId, fn ($q) => $q->where('zone_id', $zoneId))->get()
            ->each(fn (Reservation $r) => \App\Support\Notifier::infoTrajet($r, $titre, $texte));
    }

    protected function casts(): array
    {
        return [
            'depart_at' => 'datetime',
            'retour_at' => 'datetime',
            'places_total' => 'integer',
            'places_reservees' => 'integer',
            'max_par_commande' => 'integer',
            'seuil_evalue_at' => 'datetime',
            'annule_at' => 'datetime',
            'retour_apres_min' => 'integer',
            'parti_at' => 'datetime',
            'arrive_at' => 'datetime',
            'pos_at' => 'datetime',
        ];
    }

    /** Itinéraire de la bibliothèque dont ce départ vient (ou qu'il a créé). */
    public function itineraire(): BelongsTo
    {
        return $this->belongsTo(Itineraire::class);
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    public function vehicule(): BelongsTo
    {
        return $this->belongsTo(Vehicule::class);
    }

    public function controleur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'controleur_id');
    }

    /** Deuxième contrôleur à bord (facultatif) : mêmes droits que le premier. */
    public function controleur2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'controleur2_id');
    }

    /** @return list<int> contrôleurs à bord : aucun, un ou deux */
    public function idsControleurs(): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$this->controleur_id, $this->controleur2_id]))));
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    public function controleurs(): \Illuminate\Support\Collection
    {
        return collect([$this->controleur, $this->controleur2])->filter()->unique('id')->values();
    }

    public function scopeConfieA(Builder $q, int $controleur): Builder
    {
        return $q->where(fn (Builder $w) => $w->where('controleur_id', $controleur)->orWhere('controleur2_id', $controleur));
    }

    public function conducteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducteur_id');
    }

    public function tarifs(): HasMany
    {
        return $this->hasMany(DepartZone::class)->orderBy('ordre')->orderBy('heure_ramassage')->orderBy('id');
    }

    /** Où monte ce client : « Abobo · Mairie · 18h00 ». Vide si l'arrêt n'est pas connu. */
    public function ramassage(?int $zoneId, ?string $nom = null): string
    {
        $t = $zoneId ? $this->tarifs->firstWhere('zone_id', $zoneId) : null;

        return collect([$nom ?? $t?->zone?->nom, $t?->point_rdv, $t?->heure()])->filter()->unique()->implode(' · ');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function scopeOuverts(Builder $query): Builder
    {
        return $query->where('statut', 'ouvert');
    }

    /** Une commande plus grande que les places restantes est acceptée : l'équipe ajoutera un véhicule. */
    public function accepteRenfort(): bool
    {
        return \App\Support\Renfort::possible($this);
    }

    public function placesRestantes(): int
    {
        return max(0, $this->places_total - $this->places_reservees);
    }
}
