<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\ChangementArret;
use App\Models\DepartZone;
use App\Models\Reservation;
use App\Models\User;
use App\Services\SasPay;
use App\Support\Alertes;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Le client demande un autre point de ramassage sur le trajet de son car, au plus tard la veille du départ.
 * L'équipe et les agents de bord sont prévenus aussitôt ; rien ne change avant la validation de l'administrateur.
 * Déjà payé : un arrêt plus cher se règle avec l'équipe avant la validation, un arrêt moins cher n'est pas remboursé ; les billets et leurs QR codes restent les mêmes.
 */
class ChangerArret
{
    private const PAR_HEURE = 6;

    /** Pourquoi le client ne peut pas demander un autre point (null : il peut). */
    public static function refus(Reservation $r, bool $parEquipe = false): ?string
    {
        $d = $r->depart;

        return match (true) {
            ! $d || ! $r->zone_id || ! $r->billetsDisponibles() => 'Le point de ramassage de cette réservation ne peut pas être changé.',
            $d->statut === 'annule' || $d->parti_at !== null || $d->arrive_at !== null || ! $d->depart_at?->isFuture() => 'Ce départ n’est plus modifiable.',
            $r->renfort_at !== null => 'Votre groupe attend encore son véhicule : le point de ramassage pourra changer ensuite.',
            $r->billets()->whereNotNull('aller_scanne_at')->exists() => 'Un billet de cette réservation est déjà contrôlé : le point de ramassage ne change plus.',
            ! $parEquipe && now()->gte($d->depart_at->copy()->startOfDay()) => 'Le point de ramassage se change au plus tard la veille du départ. Votre rendez-vous reste celui ci-dessus.',
            default => null,
        };
    }

    /**
     * Autres points possibles : seulement les arrêts ouverts de son car.
     *
     * @return Collection<int, array{tarif: DepartZone, difference: int}> différence pour toute la réservation
     */
    public static function choix(Reservation $r): Collection
    {
        $sien = $r->depart()->with('tarifs.zone')->first();
        if (! $sien) {
            return collect();
        }
        // Prix de base comparés entre eux : une promotion obtenue à la réservation reste acquise.
        $base = (int) ($sien->tarifs->firstWhere('zone_id', $r->zone_id)?->prix ?? $r->prix_initial ?? $r->prix_unitaire);

        return $sien->tarifs
            ->filter(fn (DepartZone $t) => $t->actif && $t->zone && (int) $t->zone_id !== (int) $r->zone_id)
            ->map(fn (DepartZone $t) => ['tarif' => $t, 'difference' => ((int) $t->prix - $base) * (int) $r->quantite])->values();
    }

    /** Demande du client : arrêt choisi parmi choix(). */
    public function demander(Reservation $reservation, int $tarifId, User $client): ChangementArret
    {
        abort_unless((int) $reservation->user_id === (int) $client->id && $client->actif, 403);
        $cle = 'changer-arret:'.$reservation->id;
        if (RateLimiter::tooManyAttempts($cle, self::PAR_HEURE)) {
            $this->refuser('Vous avez envoyé plusieurs demandes. Réessayez dans une heure ou écrivez à l’agent de bord.');
        }

        [$c, $nouvelle] = DB::transaction(function () use ($reservation, $tarifId) {
            $r = $this->verrouiller($reservation);
            $choix = self::choix($r)->first(fn (array $c) => (int) $c['tarif']->id === $tarifId) ?? $this->refuser('Ce point de ramassage n’est plus disponible. Choisissez-en un autre.');
            $cible = ['nouvelle_zone_id' => $choix['tarif']->zone_id];
            $enCours = $r->changementsArret()->where('statut', ChangementArret::DEMANDE);
            // Double appui : la même demande n'est pas envoyée deux fois.
            if ($deja = (clone $enCours)->where($cible)->where('difference', $choix['difference'])->first()) {
                return [$deja, false];
            }
            $enCours->update(['statut' => ChangementArret::RETIRE]);

            return [$r->changementsArret()->create($cible + ['depart_id' => $r->depart_id, 'ancienne_zone_id' => $r->zone_id,
                'difference' => $choix['difference'], 'statut' => ChangementArret::DEMANDE]), true];
        });

        if ($nouvelle) {
            RateLimiter::hit($cle, 3600);
            $nom = $c->reservation->user?->name ?? 'Un client';
            $texte = $this->trajet($c).($c->difference !== 0 ? ' '.$c->differenceTexte().'.' : '');
            User::where('role', 'admin')->where('actif', true)->get()
                ->each(fn (User $u) => $this->alerter($u, $c, $nom.' demande un autre point de ramassage', $texte.' À valider.', url('/admin/changements-arret')));
            $this->agents($c, $nom.' demande un autre point de ramassage', $this->trajet($c).' En attente de validation par l’équipe.');
        }

        return $c;
    }

    /** Le client retire sa demande avant la réponse. */
    public function retirer(Reservation $reservation, User $client): void
    {
        abort_unless((int) $reservation->user_id === (int) $client->id, 403);
        $c = $reservation->changementsArret()->where('statut', ChangementArret::DEMANDE)->latest('id')->first();
        if ($c && ChangementArret::whereKey($c->id)->where('statut', ChangementArret::DEMANDE)->update(['statut' => ChangementArret::RETIRE])) {
            $this->agents($c, ($client->name).' garde son point de ramassage', 'Demande retirée : '.$c->avant().'.');
        }
    }

    /** L'équipe valide. À payer à la montée : le montant suit. Déjà payé : l'équipe valide après avoir reçu le supplément. */
    public function valider(ChangementArret $changement, User $admin): ChangementArret
    {
        abort_unless($admin->estAdmin(), 403);
        $reservation = $changement->reservation;
        // Même verrou que la création d'une page de paiement : le montant ne change jamais pendant un paiement.
        $verrou = Cache::lock('saspay-session:'.$reservation->id, 60);
        if (! $verrou->get()) {
            $this->refuser('Le client ouvre une page de paiement. Réessayez dans une minute.');
        }
        try {
            if ($changement->difference !== 0 && $reservation->aEncaisser() && $reservation->saspay_session_id) {
                rescue(fn () => app(SasPay::class)->verifier($reservation), report: false);
                $frais = $reservation->fresh();
                if ($frais->aEncaisser() && $frais->saspay_session_id) {
                    $this->refuser('Le client a une page de paiement ouverte avec l’ancien montant. Réessayez dans 30 minutes.');
                }
            }
            $c = DB::transaction(function () use ($changement, $reservation, $admin) {
                $r = $this->verrouiller($reservation, parEquipe: true);
                $c = ChangementArret::whereKey($changement->id)->lockForUpdate()->firstOrFail();
                if ($c->statut !== ChangementArret::DEMANDE) {
                    $this->refuser('Cette demande n’est plus en attente.');
                }
                if ((int) $r->depart_id !== (int) $c->depart_id || (int) $r->zone_id !== (int) $c->ancienne_zone_id) {
                    $this->refuser('Ce client a changé de car depuis sa demande. Refusez-la : il pourra en envoyer une nouvelle.');
                }
                $choix = self::choix($r)->first(fn (array $x) => (int) $x['tarif']->zone_id === (int) $c->nouvelle_zone_id)
                    ?? $this->refuser('Ce point n’est plus possible : l’arrêt est fermé.');
                if ($choix['difference'] !== $c->difference) {
                    $this->refuser('Le prix d’un arrêt a changé depuis la demande. Refusez-la : le client pourra en envoyer une nouvelle.');
                }

                $ancien = (int) $r->montant;
                $maj = ['zone_id' => $c->nouvelle_zone_id];
                if ($r->aEncaisser() && $c->difference !== 0) {
                    $parPlace = intdiv($c->difference, max(1, (int) $r->quantite));
                    $prix = max(0, (int) $r->prix_unitaire + $parPlace);
                    $maj += ['prix_unitaire' => $prix, 'montant' => $prix * (int) $r->quantite,
                        'prix_initial' => $r->prix_initial === null ? null : max(0, (int) $r->prix_initial + $parPlace)];
                }
                $r->update($maj);
                $c->update(['statut' => ChangementArret::ACCEPTE, 'decide_par' => $admin->id, 'decide_at' => now()]);
                Audit::noter('reservation.arret_valide', 'Point de ramassage changé : '.$r->ref, $r, ['de' => $c->avant(), 'vers' => $c->apres(), 'difference' => $c->difference, 'montant_avant' => $ancien, 'montant_apres' => (int) $r->montant], null, $admin);

                return $c;
            }, 3);
        } finally {
            $verrou->release();
        }
        $this->annoncer($c->fresh());

        return $c;
    }

    public function rejeter(ChangementArret $changement, User $admin, ?string $motif = null): void
    {
        abort_unless($admin->estAdmin(), 403);
        $motif = trim((string) $motif) ?: null;
        if (! ChangementArret::whereKey($changement->id)->where('statut', ChangementArret::DEMANDE)
            ->update(['statut' => ChangementArret::REFUSE, 'motif' => $motif, 'decide_par' => $admin->id, 'decide_at' => now()])) {
            $this->refuser('Cette demande n’est plus en attente.');
        }
        $c = $changement->fresh();
        $r = $c->reservation;
        Audit::noter('reservation.arret_refuse', 'Changement de point de ramassage refusé : '.$r->ref, $r, [], $motif, $admin);
        $ou = $r->depart?->ramassage((int) $r->zone_id, $r->zone?->nom);
        Notifier::infoTrajet($r, 'Votre point de ramassage ne change pas', 'votre demande n’a pas été acceptée'.($motif ? ' : '.rtrim($motif, '. ') : '').'. Vous montez toujours à '.$ou.'.', ['tag' => 'arret-'.$r->id]);
        $this->agents($c, ($r->user?->name ?? 'Un client').' garde son point de ramassage', 'Demande refusée par l’équipe : '.$ou.'.');
    }

    private function verrouiller(Reservation $reservation, bool $parEquipe = false): Reservation
    {
        $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
        // L'équipe peut encore répondre le jour du départ, tant que le car n'est pas parti.
        if ($refus = self::refus($r, $parEquipe)) {
            $this->refuser($refus);
        }

        return $r;
    }

    private function refuser(string $message): never
    {
        throw ValidationException::withMessages(['arret' => $message]);
    }

    /** Validé : le client reçoit son nouveau rendez-vous, les agents de bord voient d'où à où. */
    private function annoncer(ChangementArret $c): void
    {
        $r = $c->reservation->fresh(['user', 'zone', 'depart']);
        $d = $r->depart;
        $argent = match (true) {
            $c->difference === 0 => '',
            $r->statut === ReservationStatus::APayer => ' Nouveau montant à payer à la montée : '.number_format((int) $r->montant, 0, ',', ' ').' FCFA.',
            $c->difference > 0 => ' Supplément réglé avec l’équipe : '.number_format($c->difference, 0, ',', ' ').' FCFA.',
            default => ' Cet arrêt est moins cher : la différence n’est pas remboursée.',
        };
        Notifier::infoTrajet($r, 'Votre nouveau point de ramassage', 'votre demande est acceptée. Vous montez à '.$c->apres().', le '.$d->depart_at->locale('fr')->translatedFormat('l j F').'.'.$argent.' Votre billet reste valable.', ['tag' => 'arret-'.$r->id]);
        $this->agents($c, ($r->user?->name ?? 'Un client').' change de point de ramassage', $this->trajet($c).' Validé par l’équipe.');
    }

    /** « Abobo · Mairie · 16h00 → Bingerville · Carrefour · 15h30 (2 places). » */
    private function trajet(ChangementArret $c): string
    {
        $n = (int) $c->reservation->quantite;

        return $c->avant().' → '.$c->apres().($n > 1 ? ' ('.$n.' places)' : '').'.';
    }

    /** Agents de bord du car. */
    private function agents(ChangementArret $c, string $titre, string $texte): void
    {
        $c->depart?->controleurs()->each(fn (User $u) => $this->alerter($u, $c, $titre, $texte, route('controle.passagers', ['depart' => $c->depart_id])));
    }

    private function alerter(User $u, ChangementArret $c, string $titre, string $texte, string $url): void
    {
        Alertes::envoyer($u, $titre, $texte, $url, ['tag' => 'arret-'.$c->reservation_id]);
    }
}
