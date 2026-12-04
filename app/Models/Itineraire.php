<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Trajet réutilisable : arrêts dans l'ordre avec leurs prix. Créé automatiquement à l'enregistrement d'un départ
 * (voir App\Actions\Itineraires\MemoriserItineraire) ; un trajet modifié devient une nouvelle variante.
 */
class Itineraire extends Model
{
    protected $fillable = ['nom', 'commune_depart', 'empreinte', 'utilisations', 'dernier_usage_at', 'actif'];

    protected function casts(): array
    {
        return [
            'utilisations' => 'integer',
            'dernier_usage_at' => 'datetime',
            'actif' => 'boolean',
        ];
    }

    public function arrets(): HasMany
    {
        return $this->hasMany(ItineraireArret::class)->orderBy('ordre');
    }

    public function departs(): HasMany
    {
        return $this->hasMany(Depart::class);
    }

    public function scopeActifs(Builder $q): Builder
    {
        return $q->where('actif', true);
    }

    /** « Zoo → Mairie → Agripac » (les premiers et le dernier arrêt si l'itinéraire est long). */
    public function parcours(int $max = 5): string
    {
        $noms = $this->arrets->map(fn (ItineraireArret $a) => $a->zone?->nom)->filter()->values();
        if ($noms->count() > $max) {
            $noms = $noms->take($max - 1)->push('…')->push($noms->last());
        }

        return $noms->implode(' → ');
    }

    /** « 1 500 F » ou « 1 500 – 2 000 F ». */
    public function fourchettePrix(): string
    {
        $prix = $this->arrets->pluck('prix')->map(fn ($p) => (int) $p);
        if ($prix->isEmpty()) {
            return '—';
        }
        $f = fn (int $v) => number_format($v, 0, ',', ' ');

        return $prix->min() === $prix->max() ? $f($prix->min()).' F' : $f($prix->min()).' – '.$f($prix->max()).' F';
    }

    /** Libellé complet pour les listes de choix. */
    public function libelle(): string
    {
        return $this->nom.' · '.$this->arrets->count().' arrêt'.($this->arrets->count() > 1 ? 's' : '').' · '.$this->fourchettePrix();
    }
}
