<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une sortie d'argent constatée ou notée. CotaTrans ne la déclenche jamais : il demande seulement à quoi elle a servi. */
class SortieArgent extends Model
{
    protected $table = 'sorties_argent';

    public const DEPENSES = ['carburant' => 'Carburant', 'chauffeur' => 'Chauffeur ou personnel', 'location' => 'Location de véhicule', 'publicite' => 'Publicité', 'autre' => 'Autre dépense'];

    public const CATEGORIES = ['remboursement' => 'Remboursement de clients'] + self::DEPENSES
        + ['benefice' => 'Retrait personnel (bénéfice)', 'ignore' => 'Ce n’est pas une sortie d’argent'];

    public const SOURCES = ['saspay' => 'Signalé par SasPay', 'solde' => 'Baisse du solde', 'manuel' => 'Noté à la main (SasPay)', 'caisse' => 'Noté à la main (espèces ou autre)'];

    protected $fillable = ['reference', 'source', 'montant', 'fait_at', 'categorie', 'note', 'reservation_ids', 'classe_par', 'classe_at', 'constate_at'];

    protected function casts(): array
    {
        return ['montant' => 'integer', 'fait_at' => 'datetime', 'reservation_ids' => 'array', 'classe_at' => 'datetime', 'constate_at' => 'datetime'];
    }

    public function scopeAClasser(Builder $q): Builder
    {
        return $q->whereNull('categorie');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'classe_par');
    }

    protected static function booted(): void
    {
        static::deleting(fn () => false);   // une erreur se corrige, elle ne s'efface pas
    }
}
