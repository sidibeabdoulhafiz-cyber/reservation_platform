<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\JournalEmails\JournalEmailResource;
use App\Filament\Resources\Remerciements\RemerciementResource;
use App\Support\QuotaEmails;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** E-mails partis et restants aujourd'hui (tableau de bord, Remerciements, Suivi des e-mails). */
class QuotaDesEmails extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $e = QuotaEmails::etat();
        $r = QuotaEmails::remerciements();
        $reserve = QuotaEmails::reserve();
        $bloque = $r['attente'] > 0 && $e['restants'] <= $reserve;

        return [
            Stat::make('E-mails partis aujourd’hui', (string) ($e['partis'] + $e['autres']))
                ->description($e['autres'] ? $e['partis'].' par Brevo · '.$e['autres'].' par un autre service' : 'Sur '.QuotaEmails::limite().' par jour · '.($e['brevo'] ? 'vérifié avec Brevo' : 'compté par le site'))
                ->chart(QuotaEmails::semaine())->color('primary')
                ->url(JournalEmailResource::getUrl()),
            Stat::make('E-mails Brevo restants aujourd’hui', (string) $e['restants'])
                ->description($e['restants'] === 0 ? 'Limite atteinte : les billets risquent de ne plus partir' : ($e['restants'] <= $reserve ? 'Gardés pour les billets, codes et rappels' : 'Dont '.$reserve.' gardés pour les billets'))
                ->color($e['restants'] === 0 ? 'danger' : ($e['restants'] <= $reserve ? 'warning' : 'gray')),
            Stat::make('Remerciements en attente', (string) $r['attente'])
                ->description(match (true) {
                    QuotaEmails::enPause() => 'Tous en pause',
                    $bloque => 'Reprise automatique demain',
                    default => $r['envoyes'].' parti'.($r['envoyes'] > 1 ? 's' : '').' aujourd’hui',
                })
                ->color(QuotaEmails::enPause() || $bloque ? 'warning' : 'gray')
                ->url(RemerciementResource::getUrl()),
        ];
    }
}
