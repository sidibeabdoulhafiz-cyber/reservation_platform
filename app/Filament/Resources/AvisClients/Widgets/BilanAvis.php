<?php

namespace App\Filament\Resources\AvisClients\Widgets;

use App\Models\Avis;
use App\Models\CampagneEnvoi;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Compte des avis reçus, en haut de la page « Avis des clients ». Un avis par client et par événement. */
class BilanAvis extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $parNote = Avis::clients()->selectRaw('note, COUNT(*) as n')->groupBy('note')->pluck('n', 'note');
        $total = (int) $parNote->sum();
        $moyenne = $total ? $parNote->map(fn ($n, $note) => $n * $note)->sum() / $total : null;
        $essais = Avis::essais()->count();
        $demandes = CampagneEnvoi::whereNotNull('envoye_at')->count();
        $nouveaux = Avis::whereNull('vu_at')->count();

        return [
            Stat::make('Avis reçus', number_format($total, 0, ',', ' '))
                ->description(Avis::clients()->where('created_at', '>=', now()->startOfMonth())->count().' ce mois-ci · '.number_format($demandes, 0, ',', ' ').' demande'.($demandes > 1 ? 's' : '').' envoyée'.($demandes > 1 ? 's' : '').($essais ? ' · '.$essais.' essai'.($essais > 1 ? 's' : '').' en plus' : '')),
            Stat::make('Note moyenne', $moyenne === null ? '—' : number_format($moyenne, 1, ',', ' ').' sur 5')
                ->description($total ? collect([5, 4, 3, 2, 1])->map(fn ($n) => $n."★\u{00A0}:\u{00A0}".($parNote[$n] ?? 0))->implode(' · ') : 'Aucun avis pour le moment'),
            Stat::make('Nouveaux à lire', $nouveaux)->description('Rendez-les publics ou gardez-les privés')->color($nouveaux ? 'warning' : 'gray'),
            Stat::make('Publics sur le site', Avis::publics()->count())->description('Les 24 derniers choisis défilent sur l’accueil'),
        ];
    }
}
