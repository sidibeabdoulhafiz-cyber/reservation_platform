<?php

namespace App\Models;

use App\Enums\ControlePaiement;
use App\Enums\PaiementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Paiement extends Model
{
    protected $fillable = [
        'reservation_id', 'transaction_id', 'montant_declare', 'montant_attendu',
        'quantite_deduite', 'controle', 'capture_path', 'capture_hash',
        'statut', 'motif_refus', 'verifie_par', 'verifie_at', 'fournisseur', 'reseau', 'numero_payeur',
    ];

    protected function casts(): array
    {
        return [
            'montant_declare' => 'integer',
            'montant_attendu' => 'integer',
            'quantite_deduite' => 'integer',
            'controle' => ControlePaiement::class,
            'statut' => PaiementStatus::class,
            'verifie_at' => 'datetime',
        ];
    }

    private const RESEAUX = ['wave' => 'Wave', 'orange' => 'Orange Money', 'mtn' => 'MTN MoMo', 'moov' => 'Moov Money', 'djamo' => 'Djamo', 'card' => 'Carte bancaire'];

    /** Moyen choisi par le client : Wave, Orange Money, MTN MoMo, Moov Money, Djamo, carte, espèces. Null si inconnu. */
    public function moyen(): ?string
    {
        if (str_starts_with((string) $this->fournisseur, 'jour_j_')) {
            return \App\Actions\Reservations\EncaisserJourJ::MOYENS[substr((string) $this->fournisseur, 7)] ?? null;
        }
        if ($this->fournisseur !== 'saspay') {
            return 'Wave';   // reçu Wave envoyé à la main
        }
        $code = strtolower((string) $this->reseau);

        return $code === '' ? null : (self::RESEAUX[explode('_', $code)[0]] ?? ucfirst(str_replace('_', ' ', $code)));
    }

    public function consigneRemboursement(): string
    {
        $moyen = $this->moyen();

        return match (true) {
            $moyen === null => 'Payé par SasPay : regardez le moyen dans SasPay ('.substr((string) $this->transaction_id, 3).')',
            $moyen === 'Espèces' => 'Payé en espèces à la montée : demandez au client où envoyer l’argent',
            $moyen === 'Mobile money' => 'Payé en mobile money à la montée : demandez au client quel réseau',
            $moyen === 'Carte bancaire' => 'Payé par carte bancaire : remboursez depuis SasPay',
            default => 'Rembourser par '.$moyen.($this->numero_payeur ? ' au '.$this->numeroPayeurLisible() : ''),
        };
    }

    /** 2250700000001 devient 07 00 00 00 01. */
    private function numeroPayeurLisible(): string
    {
        $n = preg_replace('/\D/', '', (string) $this->numero_payeur) ?? '';

        return strlen($n) === 13 && str_starts_with($n, '225') ? implode("\u{00A0}", str_split(substr($n, 3), 2)) : '+'.$n;
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function verificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifie_par');
    }
}
