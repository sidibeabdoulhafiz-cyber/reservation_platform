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
        'places_total', 'places_reservees', 'max_par_commande', 'statut', 'seuil_evalue_at', 'annule_at', 'conducteur_id', 'parti_at', 'arrive_at', 'commune_depart', 'controleur_id',
    ];

    protected static function booted(): void
    {
        // Changement d'horaire d'un départ : on prévient les passagers qui ont payé.
        static::updated(function (Depart $d) {
            if ($d->wasChanged('depart_at') && $d->statut === 'ouvert' && $d->depart_at?->isFuture()) {
                $d->prevenirPassagers('Horaire de départ modifié', 'l’heure de départ a changé : le nouvel horaire est le '.$d->depart_at->translatedFormat('l j F à H\hi').'.');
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
        Reservation::with('user')->where('depart_id', $this->id)->where('statut', 'payee')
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

    public function conducteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducteur_id');
    }

    public function tarifs(): HasMany
    {
        return $this->hasMany(DepartZone::class)->orderBy('ordre')->orderBy('heure_ramassage')->orderBy('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function scopeOuverts(Builder $query): Builder
    {
        return $query->where('statut', 'ouvert');
    }

    public function placesRestantes(): int
    {
        return max(0, $this->places_total - $this->places_reservees);
    }
}
