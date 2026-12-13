<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Un véhicule (et son chauffeur) affecté à un voyage de groupe ou à un contrat de transport régulier. */
class AffectationTransport extends Model
{
    protected $table = 'affectations_transport';

    protected $fillable = ['vehicule_id', 'conducteur_id', 'note'];

    public function affectable(): MorphTo
    {
        return $this->morphTo();
    }

    public function vehicule(): BelongsTo
    {
        return $this->belongsTo(Vehicule::class);
    }

    public function conducteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducteur_id');
    }
}
