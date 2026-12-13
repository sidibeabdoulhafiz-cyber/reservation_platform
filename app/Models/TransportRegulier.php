<?php

namespace App\Models;

use App\Enums\StatutTransportRegulier;
use App\Support\TransportGroupe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Transport régulier à Abidjan : ramassage des élèves, des étudiants ou du personnel (matin et/ou soir), sur devis.
 * Suivi par lien secret (jeton), sans compte.
 */
class TransportRegulier extends Model
{
    protected $table = 'transports_reguliers';

    protected $fillable = [
        'ref', 'jeton', 'user_id', 'type_client', 'etablissement', 'commune_etablissement', 'adresse_etablissement', 'zones',
        'effectif', 'jours', 'service', 'heure_arrivee', 'heure_depart', 'date_debut', 'date_fin', 'besoins',
        'contact_nom', 'contact_fonction', 'contact_tel', 'contact_email', 'prix_mensuel', 'nb_vehicules', 'statut',
        'message_client', 'note_admin', 'motif_annulation', 'devis_at', 'accepte_at', 'demarre_at', 'termine_at', 'annule_at',
    ];

    protected $hidden = ['jeton'];

    protected function casts(): array
    {
        return [
            'statut' => StatutTransportRegulier::class,
            'zones' => 'array',
            'jours' => 'array',
            'effectif' => 'integer',
            'prix_mensuel' => 'integer',
            'nb_vehicules' => 'integer',
            'date_debut' => 'date',
            'date_fin' => 'date',
            'devis_at' => 'datetime',
            'accepte_at' => 'datetime',
            'demarre_at' => 'datetime',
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

    public function urlSuivi(): string
    {
        return route('regulier.suivi', $this);
    }

    public function libelleType(): string
    {
        return TransportGroupe::TYPES_CLIENT[$this->type_client] ?? $this->type_client;
    }

    public function libelleJours(): string
    {
        $jours = array_values(array_intersect(array_keys(TransportGroupe::JOURS), (array) $this->jours));
        if ($jours === ['lun', 'mar', 'mer', 'jeu', 'ven']) {
            return 'du lundi au vendredi';
        }
        if ($jours === ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam']) {
            return 'du lundi au samedi';
        }

        return mb_strtolower(implode(', ', array_map(fn ($j) => TransportGroupe::JOURS[$j], $jours)));
    }

    public function libelleService(): string
    {
        return TransportGroupe::SERVICES[$this->service] ?? $this->service;
    }

    public function libellePeriode(): string
    {
        return 'à partir du '.$this->date_debut->locale('fr')->translatedFormat('j F Y')
            .($this->date_fin ? ' jusqu’au '.$this->date_fin->locale('fr')->translatedFormat('j F Y') : '');
    }
}
