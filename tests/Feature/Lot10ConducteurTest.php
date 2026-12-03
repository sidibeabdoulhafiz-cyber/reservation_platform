<?php

namespace Tests\Feature;

use App\Livewire\Conducteur\Trajet;
use App\Mail\InfoTrajet;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class Lot10ConducteurTest extends TestCase
{
    use RefreshDatabase;

    private function monde(): array
    {
        $c = User::factory()->create(['role' => 'conducteur', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Bus', 'capacite' => 10, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Fête', 'slug' => 'f'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDay(), 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'conducteur_id' => $c->id, 'depart_at' => now()->addHours(5), 'places_total' => 10, 'places_reservees' => 3, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => 3, 'prix_unitaire' => 4321, 'montant' => 12963, 'statut' => 'payee']);

        return [$c, $d];
    }

    public function test_le_conducteur_voit_ses_trajets_sans_aucun_montant(): void
    {
        [$c, $d] = $this->monde();
        $this->actingAs($c)->get(route('conducteur.index'))->assertOk()->assertSee('Fête');
        $this->actingAs($c)->get(route('conducteur.trajet', $d))->assertOk()->assertSeeInOrder(['<b>3<span>/10</span></b>', 'passagers'], false)
            ->assertDontSee('4321')->assertDontSee('12963')->assertDontSee('12 963');
    }

    public function test_un_autre_conducteur_ou_un_client_est_refuse(): void
    {
        [, $d] = $this->monde();
        $autre = User::factory()->create(['role' => 'conducteur', 'actif' => true]);
        $this->actingAs($autre)->get(route('conducteur.trajet', $d))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'client']))->get(route('conducteur.index'))->assertForbidden();
    }

    public function test_parti_puis_arrive_previennent_une_seule_fois(): void
    {
        Mail::fake();
        [$c, $d] = $this->monde();
        $this->actingAs($c);

        Livewire::test(Trajet::class, ['depart' => $d])->call('arrive');
        $this->assertNull($d->fresh()->arrive_at);
        Mail::assertNothingSent();
        Livewire::test(Trajet::class, ['depart' => $d])->call('parti')->call('parti');
        Mail::assertSent(InfoTrajet::class, 1);
        $this->assertNotNull($d->fresh()->parti_at);

        Livewire::test(Trajet::class, ['depart' => $d])->call('arrive')->call('arrive');
        Mail::assertSent(InfoTrajet::class, 2);
        $this->assertNotNull($d->fresh()->arrive_at);
    }
}
