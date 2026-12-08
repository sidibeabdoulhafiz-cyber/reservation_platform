<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tarif VIP particulier pour une commune de départ et/ou un événement. */
class TarifVip extends Model
{
    protected $table = 'tarifs_vip';

    protected $fillable = ['categorie_vip_id', 'commune', 'evenement_id', 'aller_simple', 'aller_retour'];

    protected function casts(): array
    {
        return ['aller_simple' => 'integer', 'aller_retour' => 'integer'];
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieVip::class, 'categorie_vip_id');
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }
}
