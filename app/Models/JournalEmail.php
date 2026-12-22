<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalEmail extends Model
{
    protected $table = 'journal_emails';

    public const UPDATED_AT = null;

    protected $fillable = ['destinataire', 'sujet', 'type', 'statut', 'erreur', 'message_id', 'reservation_id', 'service', 'nombre'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'suivi_at' => 'datetime', 'nombre' => 'integer'];
    }

    /** Client (ou membre de l'équipe) qui a cette adresse. */
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'destinataire', 'email');
    }

    /** Ce que l'e-mail est devenu : echec | refuse | spam | retarde | ouvert | recu | attente | parti */
    public function resultat(): string
    {
        return match (true) {
            $this->statut !== 'remis' => 'echec',
            (bool) $this->suivi => $this->suivi,
            // Brevo confirme en général en quelques minutes ; les autres services ne confirment jamais.
            $this->service === 'brevo' && $this->created_at?->gt(now()->subDays(2)) => 'attente',
            default => 'parti',
        };
    }
}
