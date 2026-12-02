<?php

namespace Tests\Feature;

use App\Filament\Resources\Evenements\Pages\ListEvenements;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Filament\Resources\Paiements\Pages\ManagePaiements;
use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Resources\Vehicules\Pages\ManageVehicules;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Lot8DatesBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($this->admin);
    }

    public function test_chaque_liste_a_une_colonne_creee_le_triable_et_un_filtre_periode(): void
    {
        foreach ([
            ManageUsers::class => 'created_at',
            ManageReservations::class => 'created_at',
            ManagePaiements::class => 'created_at',
            ListEvenements::class => 'created_at',
            ManageVehicules::class => 'created_at',
        ] as $page => $colonne) {
            $test = Livewire::test($page)->assertSuccessful();
            $table = $test->instance()->getTable();

            $this->assertNotNull($table->getColumn($colonne), "$page : colonne $colonne absente");
            $this->assertTrue($table->getColumn($colonne)->isSortable(), "$page : colonne non triable");
            $this->assertNotNull($table->getFilter('periode'), "$page : filtre Période absent");
        }
    }

    public function test_modifie_le_est_masque_par_defaut(): void
    {
        $table = Livewire::test(ManageUsers::class)->instance()->getTable();

        $this->assertTrue($table->getColumn('updated_at')->isToggledHiddenByDefault());
        $this->assertFalse($table->getColumn('created_at')->isToggledHiddenByDefault());
    }

    public function test_les_paiements_ont_envoye_paye_et_verifie_le(): void
    {
        $table = Livewire::test(ManagePaiements::class)->instance()->getTable();

        foreach (['created_at', 'payé_le', 'verifie_at'] as $c) {
            $this->assertNotNull($table->getColumn($c), "colonne $c absente");
        }
        $this->assertNotNull($table->getFilter('periode_verif'));
    }

    public function test_le_filtre_periode_ne_garde_que_la_bonne_periode(): void
    {
        $vieux = User::factory()->create(['name' => 'Ancien Client', 'created_at' => now()->subYear()]);
        $recent = User::factory()->create(['name' => 'Nouveau Client', 'created_at' => now()->subDay()]);

        Livewire::test(ManageUsers::class)
            ->filterTable('periode', ['du' => now()->subWeek()->toDateString(), 'au' => now()->toDateString()])
            ->assertCanSeeTableRecords([$recent])
            ->assertCanNotSeeTableRecords([$vieux]);
    }

    public function test_un_client_n_accede_pas_aux_listes(): void
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($client)->get('/admin/users')->assertForbidden();
        $this->actingAs($client)->get('/admin/paiements')->assertForbidden();
    }

    public function test_l_admin_anonymise_un_client_avec_motif_et_c_est_journalise(): void
    {
        $client = User::factory()->create(['name' => 'Awa Koné', 'email' => 'awa@exemple.com', 'tel' => '0700000000', 'role' => 'client', 'actif' => true]);

        Livewire::test(ManageUsers::class)
            ->callTableAction('anonymiser', $client, ['motif' => 'Demande écrite du client'])
            ->assertHasNoTableActionErrors();

        $client->refresh();
        $this->assertSame('Compte supprimé', $client->name);
        $this->assertStringEndsWith('@anonyme.invalid', $client->email);
        $this->assertNull($client->tel);
        $this->assertFalse($client->actif);
        $this->assertDatabaseHas('journal_audit', ['action' => 'utilisateur.anonymise', 'acteur_id' => $this->admin->id, 'motif' => 'Demande écrite du client']);
    }

    public function test_l_anonymisation_demande_un_motif(): void
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);

        Livewire::test(ManageUsers::class)
            ->callTableAction('anonymiser', $client, ['motif' => ''])
            ->assertHasTableActionErrors(['motif' => 'required']);

        $this->assertNotSame('Compte supprimé', $client->fresh()->name);
    }

    public function test_on_ne_peut_pas_anonymiser_son_propre_compte_ni_le_dernier_admin(): void
    {
        Livewire::test(ManageUsers::class)->assertTableActionHidden('anonymiser', $this->admin);

        $autreAdmin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($autreAdmin);
        $this->admin->update(['role' => 'client']);
        $this->assertSame('client', $this->admin->fresh()->role);

        // « autreAdmin » est maintenant le seul administrateur : un second administrateur fictif ne peut pas le retirer.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $autreAdmin->update(['role' => 'client']);
    }

    public function test_la_fiche_utilisateur_est_proposee_et_affiche_dates_et_securite(): void
    {
        $client = User::factory()->create(['name' => 'Fiche Test', 'tel' => '0700000000', 'role' => 'client', 'actif' => true]);

        Livewire::test(ManageUsers::class)
            ->assertTableActionExists('fiche')
            ->assertTableActionVisible('fiche', $client)
            ->mountTableAction('fiche', $client);

        $html = view('filament.fiche-utilisateur', [
            'u' => $client, 'nbReservations' => 0, 'nbTrajets' => 0, 'totalPaye' => 0, 'dernieres' => collect(),
        ])->render();

        foreach (['Fiche Test', '0700000000', 'Créé le', 'Modifié le', 'Double authentification', 'Non activée', 'Aucune réservation'] as $texte) {
            $this->assertStringContainsString($texte, $html);
        }
    }
}
