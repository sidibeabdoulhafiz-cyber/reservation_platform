<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItineraireArret extends Model
{
    public $timestamps = false;

    protected $fillable = ['itineraire_id', 'zone_id', 'ordre', 'prix', 'point_rdv', 'decalage_min', 'principal', 'lat', 'lng'];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'prix' => 'integer',
            'decalage_min' => 'integer',
            'principal' => 'boolean',
        ];
    }

    public function itineraire(): BelongsTo
    {
        return $this->belongsTo(Itineraire::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }
}
