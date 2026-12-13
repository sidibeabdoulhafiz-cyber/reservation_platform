<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Cycle de vie d'un contrat de transport régulier (élèves, étudiants, personnel). */
enum StatutTransportRegulier: string implements HasColor, HasLabel
{
    case Demande = 'demande';
    case DevisEnvoye = 'devis_envoye';
    case Accepte = 'accepte';
    case EnCours = 'en_cours';
    case Termine = 'termine';
    case Annule = 'annule';

    public function getLabel(): string
    {
        return match ($this) {
            self::Demande => 'Demande reçue',
            self::DevisEnvoye => 'Devis envoyé',
            self::Accepte => 'Devis accepté, contrat en préparation',
            self::EnCours => 'Contrat en cours',
            self::Termine => 'Contrat terminé',
            self::Annule => 'Annulé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Demande => 'warning',
            self::DevisEnvoye, self::Accepte => 'info',
            self::EnCours => 'success',
            self::Termine => 'gray',
            self::Annule => 'danger',
        };
    }

    public function estFinal(): bool
    {
        return in_array($this, [self::Termine, self::Annule], true);
    }
}
