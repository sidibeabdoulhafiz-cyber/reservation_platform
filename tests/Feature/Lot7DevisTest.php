<?php

namespace Tests\Feature;

use App\Livewire\Pages\Organisateurs;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class Lot7DevisTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_bouton_devis_est_visible_sur_l_accueil_connecte_ou_non(): void
    {
        $this->get('/')->assertOk()->assertSee('Demander un devis');

        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($client)->get('/')->assertOk()->assertSee('Demander un devis');
    }

    public function test_une_demande_de_devis_est_enregistree_avec_trajet_et_budget(): void
    {
        Mail::fake();

        Livewire::test(Organisateurs::class)
            ->set('nom', 'Awa Koné')->set('email', 'awa@exemple.com')->set('tel', '0700000000')
            ->set('evenement', 'Festival des grillades')->set('participants', '2000')
            ->set('type_evenement', 'festival')->set('date_evenement', now()->addMonth()->toDateString())->set('lieu', 'Stade FHB')->set('points_ramassage', 'Yopougon')->set('horaires_inconnus', true)
            ->set('type_trajet', 'aller_simple')->set('budget', '1500000')
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertSet('envoye', true)
            ->assertDispatched('ct-conversion', type: 'devis');

        $m = Message::firstOrFail();
        $this->assertSame('organisateur', $m->type);
        $this->assertSame('aller_simple', $m->type_trajet);
        $this->assertSame(1500000, $m->budget);
    }

    public function test_un_type_de_trajet_invalide_est_refuse(): void
    {
        Livewire::test(Organisateurs::class)
            ->set('nom', 'Awa')->set('email', 'awa@exemple.com')->set('tel', '0700000000')
            ->set('evenement', 'Fête')->set('type_trajet', 'hélicoptère')
            ->call('envoyer')
            ->assertHasErrors(['type_trajet']);
    }

    public function test_un_robot_ne_declenche_pas_de_conversion(): void
    {
        Livewire::test(Organisateurs::class)
            ->set('nom', 'Bot')->set('email', 'bot@exemple.com')->set('tel', '0700000000')
            ->set('evenement', 'Spam')->set('site_web', 'http://spam.example')
            ->call('envoyer')
            ->assertNotDispatched('ct-conversion');

        $this->assertSame(0, Message::count());
    }

    public function test_la_page_organisateurs_explique_pourquoi_le_transport_fait_gagner_du_public(): void
    {
        $this->get('/organisateurs')->assertOk()
            ->assertSee('plus de public', false)
            ->assertSee('Demander mon devis');
    }
}
