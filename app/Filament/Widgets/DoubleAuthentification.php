<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/** Rappel tant que l'administrateur n'a pas activé le code de l'application. */
class DoubleAuthentification extends Widget
{
    protected string $view = 'filament.widgets.double-authentification';

    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->estAdmin() && blank(auth()->user()->getAppAuthenticationSecret());
    }
}
