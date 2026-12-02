<?php

namespace Tests\Feature;

use App\Actions\Departs\EvaluerSeuil;
use App\Mail\DepartAnnule;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\JournalAudit;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Lot9SeuilMaintienTest extends TestCase
{
    use RefreshDatabase;

    private function depart(int $payees, int $total = 10, int $dansHeures = 12): array
    {
        $v = Vehicule::create(['nom' => 'Bus', 'capacite' => $total, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Fête', 'slug' => 'fete'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(2), 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addHours($dansHeures), 'places_total' => $total, 'places_reservees' => $payees, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        $u = User::factory()->create();
        $r = null;
        if ($payees > 0) {
            $r = Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => $u->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => $payees, 'prix_unitaire' => 1000, 'montant' => 1000 * $payees, 'statut' => 'payee']);
        }

        return [$d, $r];
    }

    public function test_depart_maintenu_a_50_pourcent(): void
    {
        [$d] = $this->depart(5);
        $this->assertSame('maintenu', app(EvaluerSeuil::class)->handle($d));
        $this->assertSame('ouvert', $d->fresh()->statut);
        $this->assertNotNull($d->fresh()->seuil_evalue_at);
    }

    public function test_depart_annule_sous_50_pourcent_et_remboursement_a_faire(): void
    {
        Mail::fake();
        [$d, $r] = $this->depart(4);
        $this->assertSame('annule', app(EvaluerSeuil::class)->handle($d));

        $this->assertSame('annule', $d->fresh()->statut);
        $this->assertSame(0, $d->fresh()->places_reservees);
        $this->assertSame('annulee', $r->fresh()->statut->value);
        $this->assertTrue($r->fresh()->remboursement_a_faire);
        $this->assertNull($r->fresh()->rembourse_at);
        $this->assertSame(1, JournalAudit::where('action', 'depart.annule_seuil')->count());
        Mail::assertSent(DepartAnnule::class, 1);
    }

    public function test_evaluation_idempotente(): void
    {
        Mail::fake();
        [$d] = $this->depart(2);
        app(EvaluerSeuil::class)->handle($d);
        $this->assertSame('ignore', app(EvaluerSeuil::class)->handle($d));
        Mail::assertSent(DepartAnnule::class, 1);
    }

    public function test_la_commande_ne_touche_que_les_departs_dans_la_fenetre(): void
    {
        Mail::fake();
        [$proche] = $this->depart(1, 10, 12);
        [$loin] = $this->depart(1, 10, 100);

        $this->artisan('departs:evaluer-seuil')->assertSuccessful();

        $this->assertSame('annule', $proche->fresh()->statut);
        $this->assertSame('ouvert', $loin->fresh()->statut);
    }
}
