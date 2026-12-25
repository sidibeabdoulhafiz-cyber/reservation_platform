<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageVoyage extends Model
{
    protected $table = 'messages_voyage';

    protected $fillable = ['depart_id', 'client_id', 'auteur_id', 'de_client', 'a_tous', 'uuid', 'texte', 'lu_at'];

    protected function casts(): array
    {
        return ['de_client' => 'boolean', 'a_tous' => 'boolean', 'lu_at' => 'datetime'];
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Depart::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
