<?php

namespace App\Console\Commands;

use App\Actions\Departs\EvaluerSeuil;
use App\Models\Depart;
use Illuminate\Console\Command;

class EvaluerSeuils extends Command
{
    protected $signature = 'departs:evaluer-seuil';

    protected $description = 'Maintient ou annule les départs selon le seuil de places vendues (puis marque les remboursements à faire)';

    public function handle(EvaluerSeuil $evaluer): int
    {
        $limite = now()->addHours((int) config('cotatrans.seuil_evaluation_heures', 24));
        $n = ['maintenu' => 0, 'annule' => 0, 'ignore' => 0];

        Depart::query()->where('statut', 'ouvert')->whereNull('seuil_evalue_at')
            ->where('depart_at', '>', now())->where('depart_at', '<=', $limite)
            ->each(function (Depart $d) use ($evaluer, &$n) {
                $n[$evaluer->handle($d)]++;
            });

        $this->info("Départs maintenus : {$n['maintenu']}, annulés : {$n['annule']}.");

        return self::SUCCESS;
    }
}
