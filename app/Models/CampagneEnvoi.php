<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampagneEnvoi extends Model
{
    protected $table = 'campagne_envois';

    protected $fillable = ['campagne_id', 'user_id', 'tentatives', 'envoye_at', 'push_at', 'push_ok'];

    protected function casts(): array
    {
        return ['envoye_at' => 'datetime', 'push_at' => 'datetime', 'push_ok' => 'boolean', 'tentatives' => 'integer'];
    }

    public function campagne(): BelongsTo
    {
        return $this->belongsTo(Campagne::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** E-mails à envoyer. « Notification, sinon e-mail » attend que la notification ait été tentée. */
    public function scopeEnAttente(Builder $query): void
    {
        $query->whereNull('envoye_at')->where('tentatives', '<', Campagne::MAX_TENTATIVES)
            ->whereHas('campagne', fn ($q) => $q->whereNull('arretee_at')->whereNull('pausee_at')->where('canal', '!=', 'push'))
            ->where(fn ($q) => $q->whereNotNull('push_at')->orWhereHas('campagne', fn ($c) => $c->where('canal', '!=', 'relais')));
    }

    /** Notifications à envoyer. */
    public function scopePushEnAttente(Builder $query): void
    {
        $query->whereNull('envoye_at')->whereNull('push_at')
            ->whereHas('campagne', fn ($q) => $q->whereNull('arretee_at')->whereNull('pausee_at')->where('canal', '!=', 'email'));
    }
}
