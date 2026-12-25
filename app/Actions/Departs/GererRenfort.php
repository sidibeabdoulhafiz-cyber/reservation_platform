<?php

namespace App\Actions\Departs;

use App\Actions\Reservations\GererPlaces;
use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\Reservation;
use App\Models\Vehicule;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\Renfort;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Réservations acceptées au-delà des places d'un véhicule : leur donner un véhicule, ou les annuler et les rembourser. */
class GererRenfort
{
    /**
     * Ajoute un véhicule au même départ (même heure, mêmes arrêts, mêmes prix) et y place les groupes en attente.
     * Le nouveau départ est maintenu d'office : l'équipe s'est engagée sur ce véhicule.
     */
    public function ajouterVehicule(Depart $depart, Vehicule $vehicule, ?int $conducteurId = null): Depart
    {
        return DB::transaction(function () use ($depart, $vehicule, $conducteurId) {
            $d = Depart::with('tarifs')->whereKey($depart->getKey())->lockForUpdate()->firstOrFail();
            if ($d->statut === 'annule' || $d->depart_at->isPast()) {
                throw ValidationException::withMessages(['vehicule_id' => 'Ce départ est annulé ou déjà passé.']);
            }

            $places = (int) $vehicule->capacite;
            $attente = Renfort::enAttente()->where('depart_id', $d->id)->pluck('quantite');
            if ($places < 1 || ($attente->isNotEmpty() && $attente->min() > $places)) {
                throw ValidationException::withMessages(['vehicule_id' => 'Ce véhicule est trop petit : le plus petit groupe en attente compte '.$attente->min().' personnes.']);
            }

            $nouveau = $d->replicate(['places_reservees', 'seuil_evalue_at', 'annule_at', 'parti_at', 'arrive_at', 'pos_lat', 'pos_lng', 'pos_at', 'conducteur_id', 'controleur_id', 'controleur2_id']);
            $nouveau->fill(['vehicule_id' => $vehicule->id, 'conducteur_id' => $conducteurId, 'places_total' => $places, 'places_reservees' => 0, 'statut' => 'ouvert', 'seuil_evalue_at' => now()]);
            $nouveau->renfort_de_id = $d->renfort_de_id ?: $d->id;
            $nouveau->save();
            foreach ($d->tarifs as $t) {
                $nouveau->tarifs()->create($t->only(['zone_id', 'ordre', 'principal', 'prix', 'point_rdv', 'heure_ramassage', 'actif', 'lat', 'lng']));
            }

            $n = $this->placer($d->id, $nouveau);
            Audit::noter('depart.vehicule_ajoute', 'Véhicule supplémentaire « '.$vehicule->nom.' » pour '.$d->nom.' ('.$d->evenement?->titre.')', $nouveau, ['depart_origine' => $d->id, 'passagers_places' => $n]);

            return $nouveau->fresh();
        });
    }

    /** Des places se sont libérées (annulation, véhicule plus grand) : les groupes en attente qui tiennent montent dans ce véhicule. */
    public function absorber(int $departId): int
    {
        return DB::transaction(function () use ($departId) {
            $d = Depart::whereKey($departId)->lockForUpdate()->first();

            return $d && $d->statut === 'ouvert' && $d->depart_at->isFuture() ? $this->placer($d->id, $d) : 0;
        });
    }

    /** @return int passagers placés : ceux qui ont payé d'abord, puis par ordre d'arrivée */
    private function placer(int $origineId, Depart $cible): int
    {
        $places = app(GererPlaces::class);
        $n = 0;
        $file = Renfort::enAttente()->where('depart_id', $origineId)->orderBy('id')->lockForUpdate()->get()
            ->sortBy(fn (Reservation $r) => $r->statut === ReservationStatus::Payee ? 0 : 1);

        foreach ($file as $r) {
            if ($r->quantite > $cible->refresh()->placesRestantes()) {
                continue;
            }
            $r->update(['depart_id' => $cible->id, 'renfort_at' => null]);
            $places->bloquer($r);

            $billets = $r->billets()->where('statut', '!=', BilletStatus::Annule->value)->orderBy('id')->get();
            $sieges = $billets->isEmpty() ? [] : $places->siegesLibres($cible, $billets->count());
            $billets->each(fn ($b, $i) => $b->update(['depart_id' => $cible->id, 'siege' => $sieges[$i]]));

            $n += (int) $r->quantite;
            if ($r->statut === ReservationStatus::Payee) {
                DB::afterCommit(fn () => Notifier::infoTrajet($r->fresh(['user']), 'Votre véhicule est prêt',
                    'votre groupe a sa place : '.($cible->vehicule?->nom ? $cible->vehicule->nom.', ' : '').'départ '.$cible->nom.' le '.$cible->depart_at->locale('fr')->translatedFormat('l j F à H\hi').'. Vos billets QR restent les mêmes.'));
            }
        }

        return $n;
    }

    /**
     * Aucun véhicule trouvé : annule les réservations en attente. Celles déjà payées passent dans « Remboursement à faire ».
     *
     * @return int réservations annulées
     */
    public function rembourser(Depart $depart): int
    {
        return DB::transaction(function () use ($depart) {
            $file = Renfort::enAttente()->where('depart_id', $depart->id)->lockForUpdate()->get();
            foreach ($file as $r) {
                $payee = $r->statut === ReservationStatus::Payee;
                $r->billets()->update(['statut' => BilletStatus::Annule, 'siege' => null]);
                $r->update(['statut' => ReservationStatus::Annulee, 'expire_at' => null, 'remboursement_a_faire' => $payee]);
                Audit::noter('reservation.renfort_annulee', 'Pas de véhicule supplémentaire : '.$r->ref, $r, ['montant' => (int) $r->montant, 'a_rembourser' => $payee]);
            }
            DB::afterCommit(fn () => $file->each(fn (Reservation $r) => Notifier::departAnnule($r)));

            return $file->count();
        });
    }
}
