<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicule extends Model
{
    protected $fillable = [
        'nom', 'immatriculation', 'capacite', 'chauffeur_nom', 'chauffeur_tel', 'actif',
        'categorie', 'couleur', 'modele_3d_path', 'description', 'conducteur_id', 'marque_modele', 'categorie_vip_id', 'photos',
    ];

    protected function casts(): array
    {
        return [
            'capacite' => 'integer',
            'actif' => 'boolean',
            'photos' => 'array',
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

    /** Nom simple de la couleur (pour aider le passager à reconnaître le car). */
    public function couleurNom(): string
    {
        $hex = ltrim($this->couleurSure(), '#');
        [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
        $noms = [
            'blanc' => [245, 245, 245], 'noir' => [25, 25, 25], 'gris' => [128, 128, 128], 'argent' => [192, 192, 192],
            'rouge' => [200, 30, 30], 'orange' => [251, 114, 18], 'jaune' => [240, 200, 20], 'vert' => [30, 140, 60],
            'bleu' => [30, 90, 200], 'bleu marine' => [14, 42, 71], 'marron' => [110, 70, 40], 'beige' => [220, 200, 160],
        ];
        $meilleur = 'blanc';
        $min = PHP_INT_MAX;
        foreach ($noms as $nom => [$a, $c, $d]) {
            $e = ($r - $a) ** 2 + ($g - $c) ** 2 + ($b - $d) ** 2;
            if ($e < $min) {
                [$min, $meilleur] = [$e, $nom];
            }
        }

        return $meilleur;
    }

    /** Adresse de la photo principale (la première), ou null s'il n'y a pas de photo. */
    public function photoUrl(): ?string
    {
        $premiere = collect($this->photos ?? [])->filter()->first();

        return $premiere ? \Illuminate\Support\Facades\Storage::disk('public')->url($premiere) : null;
    }

    /** @return array<int, string> adresses de toutes les photos, dans l'ordre choisi */
    public function photosUrls(): array
    {
        return collect($this->photos ?? [])->filter()
            ->map(fn (string $p) => \Illuminate\Support\Facades\Storage::disk('public')->url($p))->values()->all();
    }

    public function modele3dUrl(): ?string
    {
        return $this->modele_3d_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->modele_3d_path) : null;
    }

    public function conducteur(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'conducteur_id');
    }

    public function categorieVip(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CategorieVip::class, 'categorie_vip_id');
    }

    public function departs(): HasMany
    {
        return $this->hasMany(Depart::class);
    }
}
