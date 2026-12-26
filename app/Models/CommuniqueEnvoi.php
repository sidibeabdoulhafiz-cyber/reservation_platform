<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un communiqué pour un client. */
class CommuniqueEnvoi extends Model
{
    public const MAX_TENTATIVES = 3;

    protected $fillable = ['communique_id', 'user_id', 'tentatives', 'notifie_at', 'envoye_at'];

    protected function casts(): array
    {
        return ['notifie_at' => 'datetime', 'envoye_at' => 'datetime', 'tentatives' => 'integer'];
    }

    /** E-mails qui doivent encore partir. */
    public function scopeEnAttente(Builder $q): void
    {
        $q->whereNull('envoye_at')->where('tentatives', '<', self::MAX_TENTATIVES)->whereHas('communique', fn ($c) => $c->whereNull('arrete_at'));
    }

    public function communique(): BelongsTo
    {
        return $this->belongsTo(Communique::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
