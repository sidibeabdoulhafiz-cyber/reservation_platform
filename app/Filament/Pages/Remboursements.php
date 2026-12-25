<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Remboursements as Cadre;
use App\Models\Reservation;
use BackedEnum;
use Filament\Pages\Page;

/** Le cadre « Remboursements » du tableau de bord, accessible directement par le menu. */
class Remboursements extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static ?string $navigationLabel = 'Remboursements';

    protected static ?string $title = 'Annulations et remboursements';

    protected static ?string $slug = 'remboursements';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = (int) Reservation::where('remboursement_a_faire', true)->whereNull('rembourse_at')->sum('quantite');

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Personnes annulées, pas encore remboursées';
    }

    protected function getHeaderWidgets(): array
    {
        return [Cadre::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
