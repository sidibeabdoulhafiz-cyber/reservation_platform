<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Cycle de vie d'une réservation de transport privé (VIP). */
enum StatutVip: string implements HasColor, HasLabel
{
    case Demande = 'demande';
    case AttenteConfirmation = 'attente_confirmation';
    case DevisEnvoye = 'devis_envoye';
    case AttentePaiement = 'attente_paiement';
    case Confirmee = 'confirmee';
    case VehiculeAffecte = 'vehicule_affecte';
    case Terminee = 'terminee';
    case Annulee = 'annulee';

    public function getLabel(): string
    {
        return match ($this) {
            self::Demande => 'Demande reçue',
            self::AttenteConfirmation => 'En attente de confirmation',
            self::DevisEnvoye => 'Devis envoyé',
            self::AttentePaiement => 'En attente de paiement',
            self::Confirmee => 'Confirmée',
            self::VehiculeAffecte => 'Véhicule affecté',
            self::Terminee => 'Terminée',
            self::Annulee => 'Annulée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Demande, self::AttenteConfirmation => 'warning',
            self::DevisEnvoye, self::AttentePaiement => 'info',
            self::Confirmee, self::VehiculeAffecte => 'success',
            self::Terminee => 'gray',
            self::Annulee => 'danger',
        };
    }

    /** Statuts qui réservent un véhicule (pour éviter deux affectations incompatibles). */
    public static function occupants(): array
    {
        return [self::AttentePaiement->value, self::Confirmee->value, self::VehiculeAffecte->value, self::DevisEnvoye->value, self::AttenteConfirmation->value, self::Demande->value];
    }

    /** L'équipe doit agir. */
    public static function aTraiter(): array
    {
        return [self::Demande->value, self::AttenteConfirmation->value];
    }

    public function estFinal(): bool
    {
        return in_array($this, [self::Terminee, self::Annulee], true);
    }
}
