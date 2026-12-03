<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicule extends Model
{
    protected $fillable = [
        'nom', 'immatriculation', 'capacite', 'chauffeur_nom', 'chauffeur_tel', 'actif',
        'categorie', 'couleur', 'modele_3d_path', 'description',
    ];

    protected function casts(): array
    {
        return [
            'capacite' => 'integer',
            'actif' => 'boolean',
        ];
    }

    public const CATEGORIES = [
        'standard' => 'Car standard',
        'minicar' => 'Mini-car',
        'vip' => 'VIP (berline / van de luxe)',
    ];

    public function categorieLibelle(): string
    {
        return self::CATEGORIES[$this->categorie] ?? 'Car';
    }

    public function couleurSure(): string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $this->couleur) ? $this->couleur : '#FB7212';
    }

    public function modele3dUrl(): ?string
    {
        return $this->modele_3d_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->modele_3d_path) : null;
    }

    public function departs(): HasMany
    {
        return $this->hasMany(Depart::class);
    }
}
