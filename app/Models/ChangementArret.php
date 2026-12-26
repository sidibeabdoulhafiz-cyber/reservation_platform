<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un client demande un autre point de ramassage sur le trajet de son car. L'équipe valide toujours. */
class ChangementArret extends Model
{
    public const DEMANDE = 'demande';

    public const ACCEPTE = 'accepte';

    public const REFUSE = 'refuse';

    public const RETIRE = 'retire';

    public const LIBELLES = [
        self::DEMANDE => 'À valider', self::ACCEPTE => 'Validé',
        self::REFUSE => 'Refusé', self::RETIRE => 'Retiré par le client',
    ];

    protected $table = 'changements_arret';

    protected $fillable = ['reservation_id', 'depart_id', 'ancienne_zone_id', 'nouvelle_zone_id', 'difference', 'statut', 'motif', 'decide_par', 'decide_at'];

    protected function casts(): array
    {
        return ['difference' => 'integer', 'decide_at' => 'datetime'];
    }

    /** Demandes encore utiles : voyage à venir et réservation toujours valable. */
    public function scopeADecider(Builder $q): void
    {
        $q->where($q->qualifyColumn('statut'), self::DEMANDE)
            ->whereHas('reservation', fn ($r) => $r->attendues()->whereHas('depart', fn ($d) => $d->where('statut', '!=', 'annule')->whereNull('parti_at')->where('depart_at', '>', now())));
    }

    /** « Abobo · Mairie · 16h00 » : point quitté, puis point demandé. */
    public function avant(): string
    {
        return $this->depart?->ramassage($this->ancienne_zone_id, $this->ancienneZone?->nom) ?: 'Ancien point';
    }

    public function apres(): string
    {
        return $this->depart?->ramassage($this->nouvelle_zone_id, $this->nouvelleZone?->nom) ?: 'Point supprimé';
    }

    /** « 500 FCFA de plus », « 500 FCFA de moins » ou « Même prix ». */
    public function differenceTexte(): string
    {
        return $this->difference === 0 ? 'Même prix' : number_format(abs($this->difference), 0, ',', ' ').' FCFA de '.($this->difference > 0 ? 'plus' : 'moins');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Depart::class);
    }

    public function ancienneZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'ancienne_zone_id');
    }

    public function nouvelleZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'nouvelle_zone_id');
    }

    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par');
    }
}
