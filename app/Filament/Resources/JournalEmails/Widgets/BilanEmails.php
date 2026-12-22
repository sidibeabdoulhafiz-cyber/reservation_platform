<?php

namespace App\Filament\Resources\JournalEmails\Widgets;

use App\Models\JournalEmail;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Bilan des 7 derniers jours : partis, reçus, non reçus, jamais partis. */
class BilanEmails extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Bilan des 7 derniers jours';

    protected function getStats(): array
    {
        $q = fn () => JournalEmail::where('created_at', '>=', now()->subDays(6)->startOfDay());
        $partis = $q()->where('statut', 'remis')->count();
        $recus = $q()->where('statut', 'remis')->whereIn('suivi', ['recu', 'ouvert', 'spam'])->count();
        $refuses = $q()->where('statut', 'remis')->where('suivi', 'refuse')->count();
        $echecs = $q()->where('statut', 'echec')->count();

        return [
            Stat::make('Partis', (string) $partis)->description('Acceptés par le service d’envoi'),
            Stat::make('Reçus, confirmés par Brevo', (string) $recus)->description(($partis - $recus - $refuses).' sans confirmation'),
            Stat::make('Partis mais non reçus', (string) $refuses)->description('Décomptés par Brevo quand même')->color($refuses ? 'warning' : 'gray'),
            Stat::make('Jamais partis', (string) $echecs)->description('Non décomptés')->color($echecs ? 'warning' : 'gray'),
        ];
    }
}
