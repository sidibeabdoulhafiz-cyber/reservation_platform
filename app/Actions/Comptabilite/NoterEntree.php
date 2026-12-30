<?php

namespace App\Actions\Comptabilite;

use App\Models\EntreeArgent;
use App\Models\TransportRegulier;
use App\Models\User;
use App\Support\Audit;
use App\Support\FraisPaiement;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** L'administrateur note de l'argent reçu en dehors du site, ou annule une ligne notée par erreur. Aucun argent n'est déplacé ici. */
class NoterEntree
{
    public function handle(array $data, User $admin): EntreeArgent
    {
        abort_unless($admin->estAdmin(), 403);
        $contrat = ($data['contrat'] ?? null) ? TransportRegulier::find((int) $data['contrat']) : null;
        $montant = (int) ($data['montant'] ?? 0);
        $quand = Carbon::parse($data['recu_at'] ?? today());
        $payeur = mb_substr(trim((string) ($data['payeur'] ?? '')) ?: (string) ($contrat?->etablissement ?: $contrat?->contact_nom), 0, 150);
        $service = $contrat ? self::service($contrat) : (string) ($data['service'] ?? '');
        $motif = match (true) {
            ($data['contrat'] ?? null) && ! $contrat => 'Ce contrat n’existe plus.',
            $montant <= 0 || $montant >= 1_000_000_000 => 'Indiquez le montant reçu.',
            $quand->isAfter(now()->endOfDay()) => 'La date est dans le futur.',
            ! isset(EntreeArgent::SERVICES[$service]) => 'Choisissez le service.',
            ! isset(EntreeArgent::MOYENS[$data['moyen'] ?? '']) => 'Choisissez le moyen de paiement.',
            $payeur === '' => 'Indiquez qui a payé.',
            default => null,
        };
        if ($motif) {
            throw ValidationException::withMessages(['entree' => $motif]);
        }
        $e = EntreeArgent::create(['montant' => $montant, 'recu_at' => $quand->toDateString(), 'service' => $service, 'moyen' => $data['moyen'], 'payeur' => $payeur,
            'note' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 500) ?: null, 'transport_regulier_id' => $contrat?->id, 'note_par' => $admin->id]);
        Audit::noter('argent.entree', 'Entrée notée : '.FraisPaiement::f($montant).', '.EntreeArgent::SERVICES[$service], $e, ['montant' => $montant, 'service' => $service], null, $admin);

        return $e;
    }

    public function annuler(EntreeArgent $entree, User $admin): bool
    {
        abort_unless($admin->estAdmin(), 403);
        $fait = (bool) EntreeArgent::whereKey($entree->getKey())->valables()->update(['annulee_at' => now()]);
        if ($fait) {
            Audit::noter('argent.entree_annulee', 'Entrée annulée : '.FraisPaiement::f($entree->montant), $entree, ['montant' => $entree->montant], null, $admin);
        }

        return $fait;
    }

    public static function service(TransportRegulier $t): string
    {
        return match ($t->type_client) { 'entreprise' => 'personnel', 'universite' => 'universitaire', default => 'scolaire' };
    }
}
