<?php

namespace App\Actions\Reservations;

use App\Enums\BilletStatus;
use App\Models\Billet;
use App\Models\Depart;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle d'un billet par un agent.
 *
 * Billet de transport (aller-retour, un billet par passager) : deux contrôles distincts.
 *  - « aller » : montée vers l'événement. Le billet reste valide pour le retour.
 *  - « retour » : montée pour le retour. Le billet est alors entièrement utilisé.
 * Billet d'entrée : un seul contrôle.
 */
class ScanBillet
{
    public const SENS = ['aller', 'retour'];

    /** Un départ peut être contrôlé de 12 h avant l'aller jusqu'à 24 h après le retour (ou l'aller sans retour). */
    public static function fenetreOuverte(Depart $depart): bool
    {
        $debut = $depart->depart_at->copy()->subHours(12);
        $fin = ($depart->retour_at ?? $depart->depart_at)->copy()->addHours(24);

        return now()->between($debut, $fin);
    }

    /**
     * @return array{statut: string, message: string, billet: ?Billet, sens: string}
     */
    public function handle(string $numero, User $acteur, string $sens = 'aller', ?int $departId = null): array
    {
        abort_unless($acteur->peutScanner(), 403);

        $numero = strtoupper(trim($numero));
        $sens = in_array($sens, self::SENS, true) ? $sens : 'aller';

        return DB::transaction(function () use ($numero, $acteur, $sens, $departId) {
            $billet = Billet::query()
                ->with(['reservation.user', 'reservation.zone', 'depart.evenement', 'typeBillet.evenement'])
                ->where('numero', $numero)
                ->lockForUpdate()
                ->first();

            if (! $billet) {
                return $this->resultat('inconnu', 'Billet inconnu. Vérifiez le numéro.', null, $sens);
            }

            if ($billet->statut === BilletStatus::Annule) {
                if ($billet->reservation?->enReprise()) {
                    return $this->resultat('annule', 'Voyage maintenu, mais le client n’a pas encore confirmé. Appelez l’équipe CotaTrans pour réactiver ce billet.', $billet, $sens);
                }
                return $this->resultat('annule', 'Ce billet a été annulé.', $billet, $sens);
            }

            // Billet de transport : l'agent doit avoir choisi le départ (véhicule et date) qu'il contrôle.
            if ($billet->depart_id && ! $departId) {
                if ($billet->statut === BilletStatus::Utilise) {
                    return $this->resultat('utilise', 'Ce billet a déjà servi (aller et retour).', $billet, $sens);
                }

                return $this->resultat('hors_date', 'Billet de transport : choisissez d’abord le départ (véhicule et heure) que vous contrôlez.', $billet, $sens);
            }

            // Départ choisi par l'agent : le billet doit être pour ce véhicule, et la date doit correspondre.
            if ($departId && $billet->depart_id) {
                $choisi = Depart::with('evenement')->find($departId);

                if (! $choisi || ! self::fenetreOuverte($choisi)) {
                    return $this->resultat('hors_date', 'Ce départ n\'est pas contrôlable à cette date. Choisissez le bon départ.', $billet, $sens);
                }

                if ((int) $billet->depart_id !== $departId) {
                    $autre = $billet->depart;
                    $ou = $autre ? ('le départ '.$autre->nom.' ('.$autre->evenement?->titre.', '.$autre->depart_at->format('d/m à H:i').')') : 'un autre départ';

                    return $this->resultat('mauvais_depart', 'Ce billet est pour un autre départ : '.$ou.'.', $billet, $sens);
                }
            }

            // Billet d'entrée : valable seulement pour son événement, son ou ses jours, et une seule fois par jour.
            if (! $billet->depart_id) {
                return $this->entree($billet, $acteur, $departId);
            }

            if ($billet->reservation?->renfort_at) {
                return $this->resultat('mauvais_depart', 'Ce groupe attend un véhicule supplémentaire : appelez l’équipe CotaTrans avant de le faire monter.', $billet, $sens);
            }

            // Paiement le jour J : pas de montée avant l'encaissement.
            $r = $billet->reservation;
            if ($r?->aEncaisser()) {
                return $this->resultat('a_encaisser', 'À encaisser avant la montée : '.number_format((int) $r->montant, 0, ',', ' ').' FCFA pour '.$r->quantite.' place'.($r->quantite > 1 ? 's' : '').' ('.$r->ref.').', $billet, $sens);
            }
            if ($r?->jour_j_at && $r->statut === \App\Enums\ReservationStatus::EnVerification) {
                return $this->resultat('non_paye', 'Le client a envoyé un reçu, pas encore validé par l’équipe. Contactez CotaTrans avant la montée.', $billet, $sens);
            }

            if ($sens === 'aller') {
                if ($billet->aller_scanne_at) {
                    return $this->resultat('utilise', 'Aller déjà contrôlé'.$this->le($billet->aller_scanne_at).'.', $billet, $sens);
                }

                if ($billet->retour_scanne_at || $billet->statut === BilletStatus::Utilise) {
                    return $this->resultat('utilise', 'Ce billet a déjà servi pour le retour.', $billet, $sens);
                }

                $billet->update([
                    'aller_scanne_at' => now(),
                    'aller_scanne_par' => $acteur->id,
                    'utilise_at' => $billet->utilise_at ?? now(),
                    'scanne_par' => $acteur->id,
                ]);

                return $this->resultat('valide', 'Aller validé. Montée autorisée.', $billet->fresh(), $sens);
            }

            // Retour
            if ($billet->retour_scanne_at) {
                return $this->resultat('utilise', 'Retour déjà contrôlé'.$this->le($billet->retour_scanne_at).'.', $billet, $sens);
            }

            $sansAller = $billet->aller_scanne_at === null;

            $billet->update([
                'retour_scanne_at' => now(),
                'retour_scanne_par' => $acteur->id,
                'statut' => BilletStatus::Utilise,
                'utilise_at' => $billet->utilise_at ?? now(),
                'scanne_par' => $acteur->id,
            ]);

            return $this->resultat(
                'valide',
                $sansAller ? 'Retour validé. Montée autorisée (aller non contrôlé).' : 'Retour validé. Montée autorisée.',
                $billet->fresh(),
                $sens,
            );
        });
    }

    /**
     * Jour du contrôle : le jour de l'événement dont la plage d'entrée contient maintenant.
     * Plage d'un jour J : de J à 5 h jusqu'au lendemain 8 h (soirées qui finissent tard).
     */
    public static function jourEnCours(\Illuminate\Support\Collection $jours): ?string
    {
        $ouverts = $jours->filter(fn ($j) => now()->between($j->copy()->setTime(5, 0), $j->copy()->addDay()->setTime(8, 0)));

        return $ouverts->sortByDesc(fn ($j) => $j->timestamp)->first()?->toDateString();
    }

    private function entree(Billet $billet, User $acteur, ?int $departId): array
    {
        $type = $billet->typeBillet;
        $evenement = $type?->evenement;

        // L'agent contrôle un départ d'un autre événement : on le signale.
        if ($departId && ($choisi = Depart::find($departId)) && $evenement && (int) $choisi->evenement_id !== (int) $evenement->id) {
            return $this->resultat('mauvais_depart', 'Ce billet d’entrée est pour un autre événement : '.$evenement->titre.'.', $billet, 'entree');
        }

        // Contrôle du jour seulement pour un événement sur plusieurs jours : un événement d'un jour garde la règle d'avant (une seule entrée).
        $jours = ($type && ($type->jour || $evenement?->surPlusieursJours())) ? $type->joursValides() : collect();
        $jour = self::jourEnCours($jours);
        if ($jours->isNotEmpty() && ! $jour) {
            $quand = $jours->map(fn ($j) => \App\Models\Evenement::libelleJour($j))->implode(', ');

            return $this->resultat('hors_date', 'Ce billet n’est pas valable aujourd’hui. Valable : '.$quand.($evenement ? ' ('.$evenement->titre.')' : '').'.', $billet, 'entree');
        }

        $entrees = $billet->entrees ?? [];
        $cle = $jour ?? 'unique';
        // Ancien contrôle (avant les jours) ou entrée de ce jour déjà faite : refus.
        if (isset($entrees[$cle]) || ($billet->statut === BilletStatus::Utilise && $entrees === [])) {
            $quand = isset($entrees[$cle]) ? \Illuminate\Support\Carbon::parse($entrees[$cle]) : $billet->utilise_at;

            return $this->resultat('utilise', ($jours->count() > 1 ? 'Entrée du '.\App\Models\Evenement::libelleJour($cle).' déjà contrôlée' : 'Billet déjà utilisé').$this->le($quand).'.', $billet, 'entree');
        }

        $entrees[$cle] = now()->toDateTimeString();
        $tousUtilises = $jours->isEmpty() || $jours->every(fn ($j) => isset($entrees[$j->toDateString()]));
        $billet->update([
            'entrees' => $entrees,
            'statut' => $tousUtilises ? BilletStatus::Utilise : $billet->statut,
            'utilise_at' => now(),
            'scanne_par' => $acteur->id,
        ]);

        $suite = $tousUtilises ? '' : ' Encore valable : '.$jours->reject(fn ($j) => isset($entrees[$j->toDateString()]))
            ->map(fn ($j) => \App\Models\Evenement::libelleJour($j))->implode(', ').'.';

        return $this->resultat('valide', 'Billet valide. Entrée autorisée'.($jours->count() > 1 ? ' pour le '.\App\Models\Evenement::libelleJour($cle) : '').'.'.$suite, $billet->fresh(), 'entree');
    }

    private function le($date): string
    {
        return $date ? ' le '.$date->format('d/m à H:i') : '';
    }

    private function resultat(string $statut, string $message, ?Billet $billet, string $sens): array
    {
        return compact('statut', 'message', 'billet', 'sens');
    }
}
