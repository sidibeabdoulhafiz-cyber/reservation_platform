<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalEmail extends Model
{
    protected $table = 'journal_emails';

    public const UPDATED_AT = null;

    protected $fillable = ['destinataire', 'sujet', 'type', 'statut', 'erreur', 'message_id', 'reservation_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
