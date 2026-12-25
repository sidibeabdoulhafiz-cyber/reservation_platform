<?php

namespace Tests\Feature;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\MarquerRembourse;
use App\Filament\Pages\Settings;
use App\Filament\Widgets\Remboursements;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\QuestionRemboursement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class Lot51QuestionRemboursementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    private Reservation $r;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-10-01 10:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->client = User::factory()->create(['name' => 'Awa Koné', 'role' => 'client', 'actif' => true, 'tel' => '0700000001']);
        $this->r = $this->annulee();
    }

    private function annulee(): Reservation
    {
        $z = Zone::firstOrCreate(['nom' => 'Abobo'], ['slug' => 'abobo', 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::firstOrCreate(['nom' => 'Car 1'], ['capacite' => 20, 'actif' => true]);
        $e = Evenement::firstOrCreate(['slug' => 'concert'], ['titre' => 'Concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2027-12-20 20:00', 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'commune_depart' => 'Abobo', 'depart_at' => '2027-12-20 18:00', 'places_total' => 20, 'places_reservees' => 2, 'max_par_commande' => 10, 'statut' => 'ouvert']);
        $r = Reservation::create(['ref' => 'CT'.strtoupper(uniqid()), 'user_id' => $this->client->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => 2, 'prix_unitaire' => 3500, 'montant' => 7000, 'statut' => 'payee']);
        app(CancelReservation::class)->handle($r, $this->admin);

        return $r->fresh();
    }

    private function page(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->client)->get(route('reservations.index'))->assertOk();
    }

    public function test_la_question_vient_apres_15_jours_et_une_seule_fois(): void
    {
        $this->assertNotNull($this->r->a_rembourser_at);
        $this->page()->assertDontSee('question-remb', false);
        $this->travel(14)->days();
        $this->page()->assertDontSee('question-remb', false);
        $this->travel(1)->days();
        $this->page()->assertSee('Avez-vous été remboursé ?')->assertSee($this->r->ref)->assertSee('7 000 FCFA')->assertSee('data-auto="1"', false);

        $this->postJson(route('remboursement.vue', $this->r))->assertOk();
        $this->page()->assertDontSee('question-remb', false);
        $this->travel(60)->days();
        $this->page()->assertDontSee('question-remb', false);
        // Il peut toujours répondre depuis sa réservation, sans fenêtre automatique.
        $this->get(route('reservations.show', $this->r))->assertOk()->assertSee('data-q-ouvrir', false)->assertSee('data-auto="0"', false);
    }

    public function test_oui_met_a_jour_le_back_office_et_se_corrige(): void
    {
        $this->actingAs($this->client)->postJson(route('remboursement.repondre', $this->r), ['reponse' => 'oui'])->assertOk()->assertJson(['rembourse' => true]);
        $this->postJson(route('remboursement.repondre', $this->r), ['reponse' => 'non'])->assertOk()->assertJson(['rembourse' => true]);
        $r = $this->r->fresh();
        $this->assertNotNull($r->rembourse_at);
        $this->assertFalse($r->remboursement_a_faire);
        $this->assertSame('oui', $r->rembourse_client);
        $this->get(route('reservations.show', $r))->assertOk()->assertSee('noté le 01/10/2027')->assertDontSee('question-remb', false);

        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('Remboursements confirmés par les clients (1)')->assertSee('Awa Koné')
            ->assertSee('Aucun remboursement en attente')->callAction('remettre', arguments: ['r' => $r->id])->assertSee('À rembourser maintenant (2 personnes)');
        $r->refresh();
        $this->assertTrue($r->remboursement_a_faire);
        $this->assertNull($r->rembourse_at);
        $this->travel(90)->days();
        $this->assertNull(QuestionRemboursement::pour($this->client), 'la question ne se répète jamais');
    }

    public function test_non_garde_le_client_dans_la_liste_avec_un_signalement(): void
    {
        $this->actingAs($this->client)->postJson(route('remboursement.repondre', $this->r), ['reponse' => 'non'])->assertOk()->assertJson(['rembourse' => false]);
        $this->assertTrue($this->r->fresh()->remboursement_a_faire);
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('Le client dit ne pas être encore remboursé');
        $this->travel(30)->days();
        $this->page()->assertDontSee('question-remb', false);
    }

    public function test_rien_si_l_equipe_a_deja_coche_rembourse(): void
    {
        app(MarquerRembourse::class)->handle($this->r, $this->admin);
        $this->travel(30)->days();
        $this->page()->assertDontSee('question-remb', false);
    }

    public function test_un_autre_client_ne_peut_pas_repondre_et_une_reponse_fausse_est_refusee(): void
    {
        $this->postJson(route('remboursement.repondre', $this->r), ['reponse' => 'oui'])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'client', 'actif' => true]))->postJson(route('remboursement.repondre', $this->r), ['reponse' => 'oui'])->assertNotFound();
        $this->postJson(route('remboursement.vue', $this->r))->assertNotFound();
        $this->actingAs($this->client)->postJson(route('remboursement.repondre', $this->r), ['reponse' => 'peut'])->assertUnprocessable();
        $this->assertNull($this->r->fresh()->rembourse_at);
    }

    public function test_deux_reservations_une_question_a_la_fois_et_delai_reglable(): void
    {
        $b = $this->annulee();
        Setting::set('remboursement_question_jours', '1');
        $this->travel(1)->days();
        $this->assertTrue(QuestionRemboursement::pour($this->client)->is($this->r));
        $this->actingAs($this->client)->postJson(route('remboursement.vue', $this->r))->assertOk();
        $this->assertTrue(QuestionRemboursement::pour($this->client)->is($b));
        // Voyage reproposé : on lui demande déjà s'il vient, pas s'il a été remboursé.
        $b->update(['reprise_proposee_at' => now()]);
        $this->assertNull(QuestionRemboursement::pour($this->client));
        Livewire::actingAs($this->admin)->test(Settings::class)->assertSet('data.remboursement_question_jours', 1);
    }
}
