<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Cycle de vie d'un voyage de groupe de ville en ville. */
enum StatutVoyageGroupe: string implements HasColor, HasLabel
{
    case Demande = 'demande';
    case DevisEnvoye = 'devis_envoye';
    case AttentePaiement = 'attente_paiement';
    case Confirme = 'confirme';
    case Termine = 'termine';
    case Annule = 'annule';

    public function getLabel(): string
    {
        return match ($this) {
            self::Demande => 'Demande reçue',
            self::DevisEnvoye => 'Devis envoyé',
            self::AttentePaiement => 'Devis accepté, en attente de paiement',
            self::Confirme => 'Confirmé',
            self::Termine => 'Terminé',
            self::Annule => 'Annulé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Demande => 'warning',
            self::DevisEnvoye, self::AttentePaiement => 'info',
            self::Confirme => 'success',
            self::Termine => 'gray',
            self::Annule => 'danger',
        };
    }

    /** Statuts pour lesquels un véhicule affecté est considéré comme pris. */
    public static function occupants(): array
    {
        return [self::Demande->value, self::DevisEnvoye->value, self::AttentePaiement->value, self::Confirme->value];
    }

    public function estFinal(): bool
    {
        return in_array($this, [self::Termine, self::Annule], true);
    }
}
