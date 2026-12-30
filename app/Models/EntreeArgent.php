<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Argent reçu en dehors du site, noté par l'administrateur. Les paiements faits sur le site sont comptés tout seuls. */
class EntreeArgent extends Model
{
    protected $table = 'entrees_argent';

    public const SERVICES = ['personnel' => 'Transport du personnel', 'scolaire' => 'Transport des élèves', 'universitaire' => 'Transport des étudiants',
        'equipe' => 'Transport des équipes et des clubs', 'groupe' => 'Voyage de groupe', 'vip' => 'Transport privé', 'evenement' => 'Cars pour les événements', 'autre' => 'Autre'];

    public const MOYENS = ['especes' => 'Espèces', 'wave' => 'Wave', 'orange' => 'Orange Money', 'mtn' => 'MTN MoMo', 'moov' => 'Moov Money', 'virement' => 'Virement bancaire', 'cheque' => 'Chèque'];

    protected $fillable = ['montant', 'recu_at', 'service', 'moyen', 'payeur', 'note', 'transport_regulier_id', 'note_par', 'annulee_at'];

    protected function casts(): array
    {
        return ['montant' => 'integer', 'recu_at' => 'date', 'annulee_at' => 'datetime'];
    }

    /** Pendant une mise à jour, le code peut arriver quelques secondes avant la table. */
    public static function pret(): bool
    {
        return Cache::get('entrees-pretes') || (Schema::hasTable('entrees_argent') && Cache::put('entrees-pretes', true, 86400));
    }

    public function scopeValables(Builder $q): Builder
    {
        return $q->whereNull('annulee_at');
    }

    public function contrat(): BelongsTo
    {
        return $this->belongsTo(TransportRegulier::class, 'transport_regulier_id');
    }

    protected static function booted(): void
    {
        static::deleting(fn () => false);
    }
}
