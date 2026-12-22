<?php

namespace App\Console\Commands;

use App\Models\Campagne;
use App\Models\CampagneEnvoi;
use App\Support\EnvoiRemerciement;
use App\Support\QuotaEmails;
use App\Support\RemerciementsAuto;
use Illuminate\Console\Command;

/**
 * Prépare les remerciements programmés (ou automatiques), envoie les notifications, puis les e-mails par petits lots : la boîte LWS accepte 120 e-mails
 * par heure (7 toutes les 5 minutes = 84), et la réserve du jour reste toujours libre pour les billets.
 */
class EnvoyerRemerciements extends Command
{
    public const LOT = 7;

    /** Les notifications ne touchent pas au quota d'e-mails : lots plus grands. */
    public const LOT_PUSH = 200;

    protected $signature = 'clients:remercier';

    protected $description = 'Prépare les remerciements programmés et envoie le prochain lot';

    public function handle(): int
    {
        RemerciementsAuto::programmer();
        Campagne::whereNull('preparee_at')->whereNull('arretee_at')->where('programmee_at', '<=', now())
            ->with('evenement')->get()
            // Événement repoussé entre-temps : on attend sa nouvelle fin.
            ->filter(fn (Campagne $c) => $c->evenement?->estTermine())
            ->each(fn (Campagne $c) => $c->evenement->statut === 'annule' ? $c->arreter() : $c->preparer());

        if (QuotaEmails::enPause()) {
            return self::SUCCESS;
        }
        $pousses = EnvoiRemerciement::pousser(CampagneEnvoi::pushEnAttente()->orderBy('id')->limit(self::LOT_PUSH)->get());
        if ($pousses) {
            $this->info($pousses.' notification(s) envoyée(s).');
        }
        if (! CampagneEnvoi::enAttente()->exists()) {
            return self::SUCCESS;
        }
        $reste = QuotaEmails::pourRemerciements();
        if ($reste === 0) {
            $this->info('Réserve du jour atteinte : les remerciements reprendront demain.');

            return self::SUCCESS;
        }

        $n = CampagneEnvoi::enAttente()->orderBy('tentatives')->orderBy('id')->limit(min(self::LOT, $reste))->get()
            ->filter(fn (CampagneEnvoi $envoi) => EnvoiRemerciement::email($envoi))->count();
        $this->info($n.' remerciement(s) envoyé(s).');

        return self::SUCCESS;
    }
}
