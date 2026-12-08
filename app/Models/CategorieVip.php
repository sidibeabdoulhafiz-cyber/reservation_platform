<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Catégorie de véhicule proposée en transport privé (berline, SUV, minibus, van…). */
class CategorieVip extends Model
{
    protected $table = 'categories_vip';

    protected $fillable = [
        'nom', 'image_path', 'places_max', 'description', 'conditions', 'mode_tarif',
        'tarif_aller_simple', 'tarif_aller_retour', 'tarif_heure', 'actif', 'ordre',
    ];

    protected function casts(): array
    {
        return [
            'places_max' => 'integer',
            'tarif_aller_simple' => 'integer',
            'tarif_aller_retour' => 'integer',
            'tarif_heure' => 'integer',
            'actif' => 'boolean',
            'ordre' => 'integer',
        ];
    }

    public function scopeActives(Builder $q): Builder
    {
        return $q->where('actif', true)->orderBy('ordre')->orderBy('places_max')->orderBy('id');
    }

    public function tarifs(): HasMany
    {
        return $this->hasMany(TarifVip::class);
    }

    public function vehicules(): HasMany
    {
        return $this->hasMany(Vehicule::class);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** « dès 45 000 F » pour la carte, ou null (sur devis). */
    public function prixDes(): ?int
    {
        if ($this->mode_tarif === 'devis') {
            return null;
        }
        $prix = collect([$this->tarif_aller_simple, $this->tarif_aller_retour])
            ->merge($this->relationLoaded('tarifs') ? $this->tarifs->flatMap(fn ($t) => [$t->aller_simple, $t->aller_retour]) : [])
            ->filter(fn ($v) => (int) $v > 0);

        return $prix->isEmpty() ? null : (int) $prix->min();
    }
}
