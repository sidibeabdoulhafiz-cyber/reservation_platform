<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Remerciement (e-mail, notification ou les deux) envoyé aux clients d'un événement, avec les services proposés. */
class Campagne extends Model
{
    /** Au-delà, l'adresse est considérée comme injoignable. */
    public const MAX_TENTATIVES = 3;

    /** Par où partent le remerciement et la demande d'avis. */
    public const CANAUX = [
        'deux' => 'Notification et e-mail', 'relais' => 'Notification, sinon e-mail', 'push' => 'Notification seulement', 'email' => 'E-mail seulement',
    ];

    protected $fillable = ['canal', 'push_texte', 'automatique', 'evenement_id', 'cree_par', 'sujet', 'message', 'services', 'evenements_a_venir', 'cible', 'clients', 'programmee_at', 'preparee_at', 'pausee_at', 'arretee_at'];

    protected $attributes = ['cible' => 'tous', 'canal' => 'email'];

    protected function casts(): array
    {
        return ['automatique' => 'boolean', 'services' => 'array', 'evenements_a_venir' => 'boolean', 'clients' => 'array',
            'programmee_at' => 'datetime', 'preparee_at' => 'datetime', 'pausee_at' => 'datetime', 'arretee_at' => 'datetime'];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    public function envois(): HasMany
    {
        return $this->hasMany(CampagneEnvoi::class);
    }

    /** Avis donnés pour l'événement remercié. */
    public function avis(): HasMany
    {
        return $this->hasMany(Avis::class, 'evenement_id', 'evenement_id')->clients();
    }

    /** Clients visés par CE remerciement, avec les choix faits dans le formulaire. */
    public function aRemercier(): Builder
    {
        return self::destinataires($this->evenement, $this->cible === 'scannes')
            ->when($this->cible === 'choix', fn ($q) => $q->whereKey(array_map('intval', (array) $this->clients)))
            ->when($this->canal === 'push', fn ($q) => self::joignables($q));
    }

    /** Clients qui ont activé les notifications sur au moins un appareil. */
    public static function joignables(Builder $query): Builder
    {
        return $query->where('alertes_actives', true)->whereHas('pushAbonnements');
    }

    /** Arrête la liste des clients. Une seule fois, même si deux administrateurs cliquent ensemble. */
    public function preparer(): int
    {
        return DB::transaction(function () {
            Evenement::whereKey($this->evenement_id)->lockForUpdate()->first();
            $this->refresh();
            if ($this->preparee_at || $this->arretee_at) {
                return 0;
            }
            $ids = $this->aRemercier()->pluck('id');
            foreach ($ids->chunk(500) as $lot) {
                CampagneEnvoi::insert($lot->map(fn ($id) => ['campagne_id' => $this->id, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());
            }
            $this->update(['preparee_at' => now()]);

            return $ids->count();
        });
    }

    /** Les e-mails restants ne partiront pas ; ces clients pourront recevoir un nouveau message corrigé. */
    public function arreter(): void
    {
        $this->update(['arretee_at' => now()]);
        $this->envois()->whereNull('envoye_at')->delete();
    }

    /** programme | pause | encours | termine | arrete */
    public function etat(): string
    {
        return match (true) {
            (bool) $this->arretee_at => 'arrete',
            ! $this->preparee_at => 'programme',
            ! $this->envois()->whereNull('envoye_at')->where('tentatives', '<', self::MAX_TENTATIVES)->exists() => 'termine',
            (bool) $this->pausee_at => 'pause',
            default => 'encours',
        };
    }

    /**
     * Clients à remercier : réservation payée et non remboursée pour cet événement, compte actif, qui n'ont pas refusé
     * ces e-mails et n'ont pas déjà été remerciés pour cet événement.
     */
    public static function destinataires(Evenement $evenement, bool $presentsSeulement = false): Builder
    {
        return User::query()->where('actif', true)->whereNull('offres_refusees_at')->whereNotNull('email')
            ->whereHas('reservations', fn ($q) => $q->where('statut', ReservationStatus::Payee->value)
                ->where('remboursement_a_faire', false)->whereNull('rembourse_at')
                ->where(fn ($w) => $w->whereHas('depart', fn ($d) => $d->where('evenement_id', $evenement->id)->where('statut', '!=', 'annule'))
                    ->orWhereHas('typeBillet', fn ($t) => $t->where('evenement_id', $evenement->id)))
                ->when($presentsSeulement, fn ($w) => $w->whereHas('billets', fn ($b) => $b->whereNotNull('utilise_at'))))
            ->whereNotIn('id', CampagneEnvoi::query()->select('user_id')
                ->whereIn('campagne_id', self::query()->select('id')->where('evenement_id', $evenement->id)));
    }
}
