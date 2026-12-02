<?php

namespace Tests\Feature;

use App\Models\Alerte;
use App\Models\PushAbonnement;
use App\Models\Setting;
use App\Models\User;
use App\Support\Alertes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Lot13AlertesTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerte_creee_puis_coupee_par_l_utilisateur_ou_l_admin(): void
    {
        $u = User::factory()->create();
        Alertes::envoyer($u, 'Salut', 'Texte');
        $this->assertSame(1, Alerte::where('user_id', $u->id)->count());

        $u->update(['alertes_actives' => false]);
        Alertes::envoyer($u, 'Muet', 'Texte');
        $this->assertSame(1, Alerte::count());

        $u->update(['alertes_actives' => true]);
        Setting::set('alertes_actives', '0');
        Alertes::envoyer($u, 'Coupé', 'Texte');
        $this->assertSame(1, Alerte::count());
    }

    public function test_page_alertes_privee_et_cloche_avec_compteur(): void
    {
        $this->get(route('alertes'))->assertRedirect();
        $u = User::factory()->create();
        Alertes::envoyer($u, 'Départ modifié', 'Nouvelle heure');
        $this->actingAs($u)->get(route('alertes'))->assertOk()->assertSee('Départ modifié')->assertSee('Alertes');
    }

    public function test_abonnement_push_reserve_a_son_proprietaire_et_https(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->postJson(route('push.abonner'), ['endpoint' => 'http://x.test/a', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertStatus(422);
        $this->actingAs($u)->postJson(route('push.abonner'), ['endpoint' => 'https://push.example/abc', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertOk();
        $this->assertSame(1, PushAbonnement::where('user_id', $u->id)->count());

        $autre = User::factory()->create();
        $this->actingAs($autre)->postJson(route('push.desabonner'), ['endpoint' => 'https://push.example/abc'])->assertOk();
        $this->assertSame(1, PushAbonnement::count());
    }

    public function test_push_indisponible_sans_cles(): void
    {
        $this->assertFalse(Alertes::pushDisponible());
    }
}
