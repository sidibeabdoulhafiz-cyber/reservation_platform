<?php

namespace Tests\Feature;

use App\Mail\InfoTrajet;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Lot12ChangementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_changer_l_horaire_previent_les_payeurs_seulement(): void
    {
        Mail::fake();
        $v = Vehicule::create(['nom' => 'Bus', 'capacite' => 10, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Fête', 'slug' => 'f', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3), 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addDay(), 'places_total' => 10, 'places_reservees' => 2, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        foreach (['payee', 'a_payer'] as $i => $statut) {
            Reservation::create(['ref' => 'CT'.$i, 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => 1, 'prix_unitaire' => 1000, 'montant' => 1000, 'statut' => $statut]);
        }

        $d->update(['places_total' => 12]);
        Mail::assertNothingSent();

        $d->update(['depart_at' => now()->addDay()->addHour()]);
        Mail::assertSent(InfoTrajet::class, 1);
    }
}
