<?php

namespace Tests\Feature;

use App\Actions\Departs\EvaluerSeuil;
use App\Filament\Resources\Departs\Pages\ManageDeparts;
use App\Filament\Widgets\Remboursements;
use App\Mail\DepartAnnule;
use App\Mail\DepartsADecider;
use App\Models\Alerte;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\JournalAudit;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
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

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'actif' => true]);
    }

    public function test_sous_50_pourcent_rien_n_est_annule_et_l_admin_est_alerte_une_seule_fois(): void
    {
        Mail::fake();
        $admin = $this->admin();
        [$d, $r] = $this->depart(4);

        $this->artisan('departs:evaluer-seuil')->assertSuccessful();
        $this->artisan('departs:evaluer-seuil')->assertSuccessful();

        $this->assertSame('ouvert', $d->fresh()->statut);
        $this->assertSame(4, $d->fresh()->places_reservees);
        $this->assertSame('payee', $r->fresh()->statut->value);
        $this->assertFalse((bool) $r->fresh()->remboursement_a_faire);
        Mail::assertNotSent(DepartAnnule::class);
        Mail::assertSent(DepartsADecider::class, 1);
        Mail::assertSent(DepartsADecider::class, fn ($m) => str_contains($m->render(), 'Rien n’a été annulé') && str_contains($m->render(), '4 place(s) réservée(s) sur 10'));
        $this->assertSame(1, Alerte::where('user_id', $admin->id)->count());
        $this->assertSame(0, Alerte::where('user_id', $r->user_id)->count());
    }

    public function test_sans_client_ou_hors_fenetre_aucune_alerte(): void
    {
        Mail::fake();
        $this->admin();
        $this->depart(0);
        [$loin] = $this->depart(1, 10, 100);

        $this->artisan('departs:evaluer-seuil')->assertSuccessful();

        $this->assertSame('ouvert', $loin->fresh()->statut);
        Mail::assertNothingSent();
    }

    public function test_seul_un_admin_annule_depuis_le_tableau_de_bord(): void
    {
        Mail::fake();
        [$d, $r] = $this->depart(4);
        try {
            app(EvaluerSeuil::class)->annuler($d, $r->user);
            $this->fail('Un client ne doit pas pouvoir annuler un départ.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame('ouvert', $d->fresh()->statut);

        Livewire::actingAs($this->admin())->test(Remboursements::class)
            ->assertSee('Annuler ce départ')->assertSee('Maintenir')
            ->callAction('annulerDepart', arguments: ['d' => $d->id])->assertHasNoErrors();

        $this->assertSame('annule', $d->fresh()->statut);
        $this->assertSame(0, $d->fresh()->places_reservees);
        $this->assertSame('annulee', $r->fresh()->statut->value);
        $this->assertTrue($r->fresh()->remboursement_a_faire);
        $this->assertNull($r->fresh()->rembourse_at);
        $this->assertSame(1, JournalAudit::where('action', 'depart.annule_par_admin')->count());
        Mail::assertSent(DepartAnnule::class, 1);

        $this->assertFalse(app(EvaluerSeuil::class)->annuler($d, $this->admin()));
        Mail::assertSent(DepartAnnule::class, 1);
    }

    public function test_l_admin_annule_depuis_la_liste_des_departs(): void
    {
        Mail::fake();
        [$d, $r] = $this->depart(8);
        Livewire::actingAs($this->admin())->test(ManageDeparts::class)
            ->callAction(TestAction::make('annulerDepart')->table($d))->assertHasNoErrors();
        $this->assertSame('annule', $d->fresh()->statut);
        $this->assertTrue($r->fresh()->remboursement_a_faire);
    }

    public function test_l_admin_maintient_le_depart(): void
    {
        Mail::fake();
        [$d, $r] = $this->depart(2);
        Livewire::actingAs($this->admin())->test(Remboursements::class)
            ->callAction('maintenir', arguments: ['d' => $d->id])->assertHasNoErrors()->assertDontSee('Annuler ce départ');

        $this->assertNotNull($d->fresh()->seuil_evalue_at);
        $this->assertSame('payee', $r->fresh()->statut->value);
        $this->artisan('departs:evaluer-seuil')->assertSuccessful();
        Mail::assertNothingSent();
    }
}
