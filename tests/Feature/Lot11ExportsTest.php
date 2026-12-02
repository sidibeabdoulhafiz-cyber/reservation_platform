<?php

namespace Tests\Feature;

use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\JournalAudit;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Support\ExportXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Lot11ExportsTest extends TestCase
{
    use RefreshDatabase;

    private function depart(): Depart
    {
        $v = Vehicule::create(['nom' => 'Bus', 'capacite' => 10, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Fête', 'slug' => 'f'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDay(), 'statut' => 'publie']);

        return Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addHours(5), 'places_total' => 10, 'places_reservees' => 2, 'max_par_commande' => 8, 'statut' => 'ouvert']);
    }

    public function test_les_formules_sont_neutralisees(): void
    {
        $this->assertSame("'=1+1", ExportXlsx::sur('=1+1'));
        $this->assertSame('Awa', ExportXlsx::sur('Awa'));
        $this->assertSame(5, ExportXlsx::sur(5));
    }

    public function test_export_reservations_telecharge_et_journalise(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $d = $this->depart();
        Reservation::create(['ref' => 'CT1', 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => 2, 'prix_unitaire' => 1000, 'montant' => 2000, 'statut' => 'payee']);

        Livewire::test(ManageReservations::class)->callAction('exporter')->assertFileDownloaded();
        $this->assertSame(1, JournalAudit::where('action', 'export.reservations')->count());
    }

    public function test_liste_passagers_sans_montant_et_reservee_au_personnel(): void
    {
        $d = $this->depart();
        $client = User::factory()->create(['name' => 'Awa Koné', 'role' => 'client']);
        Reservation::create(['ref' => 'CT2', 'user_id' => $client->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => 2, 'prix_unitaire' => 7777, 'montant' => 15554, 'statut' => 'payee', 'passagers' => ['Awa Koné', 'Moussa']]);

        $this->actingAs($client)->get(route('departs.liste', $d))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]))->get(route('departs.liste', $d))
            ->assertOk()->assertSee('Moussa')->assertSee('2 passager(s)')->assertDontSee('7777')->assertDontSee('15554');
    }
}
