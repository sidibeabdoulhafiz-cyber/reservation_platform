<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\StatutVoyageGroupe;
use App\Support\TransportGroupe;
use App\Support\TransportVip;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Voyage de groupe de ville en ville (ex. Abidjan → Bouaké), sur devis.
 * Suivi par lien secret (jeton), sans compte ; le paiement en ligne passe par une réservation de type « groupe ».
 */
class VoyageGroupe extends Model
{
    protected $table = 'voyages_groupe';

    protected $fillable = [
        'ref', 'jeton', 'user_id', 'ville_depart', 'lieu_depart', 'ville_arrivee', 'lieu_arrivee', 'aller_at', 'aller_retour', 'retour_at',
        'nb_personnes', 'nb_vehicules', 'motif', 'besoins', 'organisation', 'contact_nom', 'contact_tel', 'contact_email',
        'prix_final', 'statut', 'message_client', 'note_admin', 'motif_annulation',
        'devis_at', 'accepte_at', 'confirme_at', 'termine_at', 'annule_at',
    ];

    protected $hidden = ['jeton'];

    protected function casts(): array
    {
        return [
            'statut' => StatutVoyageGroupe::class,
            'aller_at' => 'datetime',
            'retour_at' => 'datetime',
            'aller_retour' => 'boolean',
            'nb_personnes' => 'integer',
            'nb_vehicules' => 'integer',
            'prix_final' => 'integer',
            'devis_at' => 'datetime',
            'accepte_at' => 'datetime',
            'confirme_at' => 'datetime',
            'termine_at' => 'datetime',
            'annule_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'jeton';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function affectations(): MorphMany
    {
        return $this->morphMany(AffectationTransport::class, 'affectable');
    }

    /** Lignes de paiement (réservations de type « groupe »). */
    public function paiements(): HasMany
    {
        return $this->hasMany(Reservation::class, 'voyage_groupe_id');
    }

    public function urlSuivi(): string
    {
        return route('groupe.suivi', $this);
    }

    public function montantPaye(): int
    {
        return (int) $this->paiements()->where('statut', ReservationStatus::Payee->value)->sum('montant');
    }

    public function resteAPayer(): int
    {
        return max(0, (int) $this->prix_final - $this->montantPaye());
    }

    /** Acompte (même pourcentage que le transport privé), arrondi à la centaine, ou null s'il n'est pas proposé. */
    public function montantAcompte(): ?int
    {
        $pct = TransportVip::acomptePct();
        if ($pct <= 0 || ! $this->prix_final || $this->montantPaye() > 0) {
            return null;
        }
        $acompte = (int) (ceil($this->prix_final * $pct / 100 / 100) * 100);

        return $acompte < $this->prix_final ? $acompte : null;
    }

    public function paiementEnCours(): ?Reservation
    {
        return $this->paiements()
            ->whereIn('statut', [ReservationStatus::APayer->value, ReservationStatus::EnVerification->value])
            ->latest('id')->first();
    }

    public function peutPayer(): bool
    {
        return in_array($this->statut, [StatutVoyageGroupe::AttentePaiement, StatutVoyageGroupe::Confirme], true)
            && (int) $this->prix_final > 0 && $this->resteAPayer() > 0 && $this->aller_at->isFuture();
    }

    /** Période pendant laquelle les véhicules et chauffeurs affectés sont pris. */
    public function debutOccupation(): CarbonInterface
    {
        return $this->aller_at->copy()->subMinutes(30);
    }

    public function finOccupation(): CarbonInterface
    {
        return ($this->retour_at ?? $this->aller_at)->copy()->addHours(TransportGroupe::DUREE_OCCUPATION_HEURES);
    }

    public function trajet(): string
    {
        return $this->ville_depart.' → '.$this->ville_arrivee.($this->aller_retour ? ' (aller-retour)' : '');
    }

    public function libelleMotif(): ?string
    {
        return $this->motif ? (TransportGroupe::MOTIFS[$this->motif] ?? $this->motif) : null;
    }
}
