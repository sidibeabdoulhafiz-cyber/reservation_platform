<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\StatutVip;
use App\Support\TransportVip;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Réservation de transport privé : un véhicule entier pour un client et son groupe.
 * Les paiements (total, acompte, solde) sont des réservations de type « vip » (circuit SasPay / Wave existant).
 */
class ReservationVip extends Model
{
    protected $table = 'reservations_vip';

    protected $fillable = [
        'ref', 'user_id', 'evenement_id', 'categorie_vip_id', 'commune_depart', 'adresse_depart', 'destination',
        'depart_at', 'aller_retour', 'retour_at', 'heures_dispo', 'nb_personnes', 'besoins',
        'contact_nom', 'contact_tel', 'contact_email', 'prix_estime', 'prix_final', 'statut',
        'vehicule_id', 'conducteur_id', 'message_client', 'note_admin', 'motif_annulation',
        'confirme_at', 'termine_at', 'annule_at',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutVip::class,
            'depart_at' => 'datetime',
            'retour_at' => 'datetime',
            'aller_retour' => 'boolean',
            'heures_dispo' => 'integer',
            'nb_personnes' => 'integer',
            'prix_estime' => 'integer',
            'prix_final' => 'integer',
            'confirme_at' => 'datetime',
            'termine_at' => 'datetime',
            'annule_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'ref';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieVip::class, 'categorie_vip_id');
    }

    public function vehicule(): BelongsTo
    {
        return $this->belongsTo(Vehicule::class);
    }

    public function conducteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducteur_id');
    }

    /** Lignes de paiement (réservations de type « vip »). */
    public function paiements(): HasMany
    {
        return $this->hasMany(Reservation::class, 'reservation_vip_id');
    }

    public function montantPaye(): int
    {
        return (int) $this->paiements()->where('statut', ReservationStatus::Payee->value)->sum('montant');
    }

    public function resteAPayer(): int
    {
        return max(0, (int) $this->prix_final - $this->montantPaye());
    }

    /** Montant de l'acompte (arrondi à la centaine supérieure), ou null si l'acompte n'est pas proposé. */
    public function montantAcompte(): ?int
    {
        $pct = TransportVip::acomptePct();
        if ($pct <= 0 || ! $this->prix_final || $this->montantPaye() > 0) {
            return null;
        }
        $acompte = (int) (ceil($this->prix_final * $pct / 100 / 100) * 100);

        return $acompte < $this->prix_final ? $acompte : null;
    }

    /** Paiement commencé et pas encore abouti (à payer ou reçu en vérification). */
    public function paiementEnCours(): ?Reservation
    {
        return $this->paiements()
            ->whereIn('statut', [ReservationStatus::APayer->value, ReservationStatus::EnVerification->value])
            ->latest('id')->first();
    }

    public function peutPayer(): bool
    {
        return in_array($this->statut, [StatutVip::AttentePaiement, StatutVip::Confirmee, StatutVip::VehiculeAffecte], true)
            && (int) $this->prix_final > 0 && $this->resteAPayer() > 0 && $this->depart_at->isFuture();
    }

    /** Période pendant laquelle le véhicule et le chauffeur sont pris (marge de 30 min avant et après). */
    public function debutOccupation(): CarbonInterface
    {
        return $this->depart_at->copy()->subMinutes(30);
    }

    public function finOccupation(): CarbonInterface
    {
        $fin = $this->retour_at
            ?? ($this->heures_dispo ? $this->depart_at->copy()->addHours($this->heures_dispo) : $this->depart_at->copy()->addHours(3));

        return $fin->copy()->addMinutes(30);
    }

    public function trajet(): string
    {
        return $this->commune_depart.' → '.$this->destination.($this->aller_retour ? ' (aller-retour)' : '');
    }
}
