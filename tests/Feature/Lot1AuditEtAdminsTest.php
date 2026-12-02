<?php

namespace Tests\Feature;

use App\Actions\Reservations\RefusePayment;
use App\Models\JournalAudit;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Lot1AuditEtAdminsTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_action_sensible_est_journalisee_sans_secret(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);

        Audit::noter('test.action', 'Essai', $admin, ['montant' => 5000, 'password' => 'secret123', 'imbrique' => ['token' => 'x', 'ok' => 1]], 'Parce que', $admin);

        $ligne = JournalAudit::firstOrFail();
        $this->assertSame($admin->id, $ligne->acteur_id);
        $this->assertSame('Parce que', $ligne->motif);
        $this->assertSame(['montant' => 5000, 'imbrique' => ['ok' => 1]], $ligne->details);
        $this->assertStringNotContainsString('secret123', json_encode($ligne->toArray()));
    }

    public function test_le_journal_ne_peut_etre_ni_modifie_ni_supprime(): void
    {
        Audit::noter('test.action', 'Essai');
        $ligne = JournalAudit::firstOrFail();

        $ligne->update(['resume' => 'Modifié']);
        $ligne->delete();

        $this->assertSame('Essai', $ligne->fresh()->resume);
    }

    public function test_un_admin_ne_peut_pas_changer_son_propre_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($admin);

        $this->expectException(ValidationException::class);
        $admin->update(['role' => 'client']);
    }

    public function test_le_dernier_admin_actif_ne_peut_pas_etre_retire(): void
    {
        $dernier = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $autre = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $this->actingAs($autre);

        try {
            $dernier->update(['role' => 'client']);
            $this->fail('Le dernier administrateur a pu être retiré.');
        } catch (ValidationException) {
            $this->assertSame('admin', $dernier->fresh()->role);
        }

        try {
            $dernier->update(['actif' => false]);
            $this->fail('Le dernier administrateur a pu être désactivé.');
        } catch (ValidationException) {
            $this->assertTrue($dernier->fresh()->actif);
        }
    }

    public function test_un_admin_peut_etre_retire_s_il_en_reste_un_autre(): void
    {
        $a = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $b = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($a);

        $b->update(['role' => 'client']);

        $this->assertSame('client', $b->fresh()->role);
        $this->assertDatabaseHas('journal_audit', ['action' => 'utilisateur.droits', 'acteur_id' => $a->id, 'cible_id' => $b->id]);
    }

    public function test_changer_le_mot_de_passe_est_journalise_sans_le_mot_de_passe(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($admin);

        $client->update(['password' => 'NouveauMdp123']);

        $this->assertDatabaseHas('journal_audit', ['action' => 'utilisateur.mot_de_passe', 'cible_id' => $client->id]);
        $this->assertStringNotContainsString('NouveauMdp123', JournalAudit::all()->toJson());
    }

    public function test_seul_un_admin_voit_le_journal_d_audit(): void
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($client)->get('/admin/journal-audits')->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($admin)->get('/admin/journal-audits')->assertOk();
    }

    public function test_un_client_ne_peut_pas_refuser_un_paiement(): void
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $paiement = new \App\Models\Paiement;

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RefusePayment::class)->handle($paiement, $client, 'x');
    }

    public function test_la_page_profil_admin_propose_la_double_authentification(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);

        $this->actingAs($admin)->get('/admin/profile')->assertOk()->assertSee('uthenticat');
    }

    public function test_le_dernier_admin_ne_peut_pas_anonymiser_son_compte(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($admin);

        $this->expectException(ValidationException::class);
        app(\App\Actions\Compte\SupprimerDonnees::class)->handle($admin);
    }
}
