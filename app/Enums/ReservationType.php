<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ReservationType: string implements HasLabel
{
    case Transport = 'transport';
    case Billet = 'billet';
    case Vip = 'vip';
    case Groupe = 'groupe';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transport => 'Place en véhicule',
            self::Billet => 'Billet d\'événement',
            self::Vip => 'Transport privé (VIP)',
            self::Groupe => 'Voyage de groupe',
        };
    }

    public function prefixBillet(): string
    {
        return match ($this) {
            self::Transport => 'TR',
            self::Billet => 'EV',
            self::Vip => 'VP',
            self::Groupe => 'VG',
        };
    }
}
