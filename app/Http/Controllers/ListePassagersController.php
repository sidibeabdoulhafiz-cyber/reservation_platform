<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\Reservation;
use App\Support\Audit;

/** Liste imprimable des passagers payés d'un départ (à enregistrer en PDF avec « Imprimer » du navigateur). Sans montants. */
class ListePassagersController extends Controller
{
    public function __invoke(Depart $depart)
    {
        $u = auth()->user();
        abort_unless($u?->actif && ($u->estAdmin() || $u->peutScanner() || ($u->estConducteur() && $depart->conducteur_id === $u->id)), 403);

        $reservations = Reservation::with(['user', 'zone'])->where('depart_id', $depart->id)
            ->where('statut', ReservationStatus::Payee->value)->orderBy('zone_id')->orderBy('id')->get();

        Audit::noter('depart.liste_consultee', "Liste des passagers du départ {$depart->id}", $depart, ['reservations' => $reservations->count()]);

        return view('departs.liste', ['depart' => $depart->load(['evenement', 'vehicule', 'conducteur']), 'reservations' => $reservations]);
    }
}
