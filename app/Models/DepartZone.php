<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartZone extends Model
{
    protected $table = 'depart_zone';

    protected $fillable = [
        'depart_id', 'zone_id', 'ordre', 'principal', 'prix', 'point_rdv', 'heure_ramassage', 'actif', 'lat', 'lng',
    ];

    protected static function booted(): void
    {
        // Changement de lieu ou d'heure de ramassage : on prévient les passagers de cet arrêt.
        static::updated(function (DepartZone $t) {
            if ($t->wasChanged(['point_rdv', 'heure_ramassage']) && $t->depart?->depart_at?->isFuture()) {
                $t->depart->prevenirPassagers('Point de ramassage modifié', 'le ramassage à '.($t->zone?->nom ?? 'votre arrêt').' a changé : '.trim(($t->point_rdv ?: '').' '.($t->heure_ramassage ? 'à '.substr((string) $t->heure_ramassage, 0, 5) : '')).'.', (int) $t->zone_id);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'prix' => 'integer',
            'actif' => 'boolean',
            'principal' => 'boolean',
            'ordre' => 'integer',
            'car_passe_at' => 'datetime',
        ];
    }

    /** Prix calculé (promotion comprise), en mémoire seulement : voir App\Support\Tarification. */
    public ?array $tarifCalcule = null;

    /** @return array{prix: int, prix_initial: int, promotion: ?Promotion} */
    public function tarifApplique(): array
    {
        return $this->tarifCalcule ??= \App\Support\Tarification::pour($this);
    }

    /** Prix payé par le client aujourd'hui (promotion comprise). Le prix de base reste dans « prix ». */
    public function prixApplique(): int
    {
        return $this->tarifApplique()['prix'];
    }

    public function promotionAppliquee(): ?Promotion
    {
        return $this->tarifApplique()['promotion'];
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Depart::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Heure de passage au format 18h30. */
    public function heure(): ?string
    {
        if (! $this->heure_ramassage) {
            return null;
        }

        return str_replace(':', 'h', substr((string) $this->heure_ramassage, 0, 5));
    }
}
