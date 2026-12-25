<?php

namespace App\Console\Commands;

use App\Actions\Departs\EvaluerSeuil;
use App\Models\Depart;
use App\Models\JournalAudit;
use App\Models\Reservation;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Console\Command;

class EvaluerSeuils extends Command
{
    protected $signature = 'departs:evaluer-seuil';

    protected $description = 'Signale à l’administrateur les départs peu remplis (n’annule jamais rien)';

    private const SIGNALE = 'depart.a_decider';

    public function handle(EvaluerSeuil $evaluer): int
    {
        $limite = now()->addHours((int) config('cotatrans.seuil_evaluation_heures', 24));
        $maintenus = 0;
        $aSignaler = collect();

        Depart::query()->with(['evenement', 'tarifs.zone'])->where('statut', 'ouvert')->whereNull('seuil_evalue_at')
            ->where('depart_at', '>', now())->where('depart_at', '<=', $limite)->orderBy('depart_at')->get()
            ->each(function (Depart $d) use ($evaluer, &$maintenus, $aSignaler) {
                $etat = $evaluer->handle($d);
                $maintenus += $etat === 'maintenu' ? 1 : 0;
                // Une seule alerte par départ, et seulement s'il a des clients.
                if ($etat === 'a_decider' && Reservation::where('depart_id', $d->id)->attendues()->exists()
                    && ! JournalAudit::where('action', self::SIGNALE)->where('cible_type', 'Depart')->where('cible_id', $d->id)->exists()) {
                    $aSignaler->push($d);
                }
            });

        if ($aSignaler->isNotEmpty()) {
            $aSignaler->each(fn (Depart $d) => Audit::noter(self::SIGNALE, "Départ {$d->id} peu rempli : décision demandée à l’administrateur.", $d));
            Notifier::departsADecider($aSignaler);
        }

        $this->info("Départs maintenus : {$maintenus}, signalés à l’administrateur : {$aSignaler->count()}.");

        return self::SUCCESS;
    }
}
