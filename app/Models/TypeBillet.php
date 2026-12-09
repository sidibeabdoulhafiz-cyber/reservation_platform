<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TypeBillet extends Model
{
    protected $table = 'types_billets';

    protected $fillable = [
        'evenement_id', 'jour', 'nom', 'description', 'prix', 'quota', 'vendus',
        'max_par_commande', 'vente_debut_at', 'vente_fin_at', 'actif', 'ordre',
    ];

    protected function casts(): array
    {
        return [
            'prix' => 'integer',
            'quota' => 'integer',
            'vendus' => 'integer',
            'max_par_commande' => 'integer',
            'vente_debut_at' => 'datetime',
            'vente_fin_at' => 'datetime',
            'actif' => 'boolean',
            'jour' => 'date',
        ];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function enVente(): bool
    {
        if (! $this->actif) {
            return false;
        }

        $now = now();

        if ($this->vente_debut_at && $now->lt($this->vente_debut_at)) {
            return false;
        }

        if ($this->vente_fin_at && $now->gt($this->vente_fin_at)) {
            return false;
        }

        return true;
    }

    /**
     * Jours où ce billet d'entrée permet d'entrer : son jour, sinon tous les jours de l'événement (pass).
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Carbon>
     */
    public function joursValides(): \Illuminate\Support\Collection
    {
        if ($this->jour) {
            return collect([$this->jour->copy()->startOfDay()]);
        }

        return $this->evenement?->joursListe() ?? collect();
    }

    /** Texte du jour pour le client : « jeu. 25 déc. », « Pass 2 jours » ou null pour un événement d'un seul jour. */
    public function libelleValidite(): ?string
    {
        if ($this->jour) {
            return Evenement::libelleJour($this->jour);
        }
        $n = $this->evenement?->joursListe()->count() ?? 1;

        return $n > 1 ? 'Pass '.$n.' jours' : null;
    }

    public function placesRestantes(): int
    {
        return max(0, $this->quota - $this->vendus);
    }
}
