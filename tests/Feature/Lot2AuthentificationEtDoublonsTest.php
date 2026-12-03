<?php

namespace Tests\Feature;

use App\Actions\Reservations\CreateReservation;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Lot2AuthentificationEtDoublonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mot_de_passe_oublie_repond_pareil_que_le_compte_existe_ou_non(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'existe@exemple.com']);

        $existe = $this->post('/forgot-password', ['email' => 'existe@exemple.com']);
        $inconnu = $this->post('/forgot-password', ['email' => 'inconnu@exemple.com']);

        $existe->assertSessionHas('status')->assertSessionHasNoErrors();
        $inconnu->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->assertSame(session('status'), $existe->getSession()->get('status'));
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertNothingSentTo(User::factory()->make(['email' => 'inconnu@exemple.com']));
    }

    public function test_mot_de_passe_oublie_est_limite(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "a$i@exemple.com"])->assertSessionHasNoErrors();
        }

        $this->post('/forgot-password', ['email' => 'a9@exemple.com'])->assertStatus(429);
    }

    public function test_inscription_limitee_par_adresse_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', [
                'name' => "Test $i", 'tel' => '07000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'email' => "u$i@exemple.com", 'password' => 'Motdepasse1',
            ]);
            auth()->logout();
        }

        $this->post('/register', [
            'name' => 'Trop', 'tel' => '0700000099', 'email' => 'trop@exemple.com', 'password' => 'Motdepasse1',
        ])->assertStatus(429);
    }

    public function test_double_clic_ne_cree_qu_une_reservation(): void
    {
        [$client, $depart, $zone] = $this->catalogue();
        $choix = ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 2];

        $a = app(CreateReservation::class)->handle($client, $choix);
        $b = app(CreateReservation::class)->handle($client, $choix);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Reservation::count());
        $this->assertSame(2, $depart->fresh()->places_reservees);
    }

    public function test_deux_requetes_simultanees_sont_bloquees_par_le_verrou(): void
    {
        [$client, $depart, $zone] = $this->catalogue();
        $verrou = Cache::lock('creation-reservation:'.$client->id, 10);
        $this->assertTrue($verrou->get());

        try {
            $this->expectException(ValidationException::class);
            app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 1]);
        } finally {
            $verrou->release();
            $this->assertSame(0, Reservation::count());
        }
    }

    public function test_un_choix_different_cree_bien_une_autre_reservation(): void
    {
        [$client, $depart, $zone] = $this->catalogue();

        app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 1]);
        app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 2]);

        $this->assertSame(2, Reservation::count());
    }

    public function test_le_client_peut_refaire_la_meme_reservation_apres_quelques_secondes(): void
    {
        [$client, $depart, $zone] = $this->catalogue();
        $choix = ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 1];

        app(CreateReservation::class)->handle($client, $choix);
        $this->travel(30)->seconds();
        app(CreateReservation::class)->handle($client, $choix);

        $this->assertSame(2, Reservation::count());
    }

    public function test_plusieurs_reservations_non_payees_jusqu_a_la_limite_reglable(): void
    {
        [$client, $depart, $zone] = $this->catalogue();
        Setting::set('max_reservations_a_payer', '3');

        foreach ([1, 2, 3] as $q) {
            app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => $q]);
        }
        $this->assertSame(3, Reservation::count());

        try {
            app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 4]);
            $this->fail('La limite aurait dû s’appliquer');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('3 réservations à payer', $e->getMessage());
        }

        // Les réservations payées ne comptent pas dans la limite.
        Reservation::query()->update(['statut' => 'payee']);
        app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 4]);
        $this->assertSame(4, Reservation::count());
    }

    public function test_les_reservations_en_cours_sont_visibles_et_comptees(): void
    {
        [$client, $depart, $zone] = $this->catalogue();
        $a = app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 1]);
        app(CreateReservation::class)->handle($client, ['type' => 'transport', 'depart_id' => $depart->id, 'zone_id' => $zone->id, 'quantite' => 2]);

        $this->actingAs($client)->get(route('reservations.index'))->assertOk()->assertSee('À faire maintenant')->assertSee('<span class="tab-badge" aria-label="2">2</span>', false);
        $this->actingAs($client)->get(route('reservations.show', $a))->assertOk()->assertSee('1 autre réservation en cours');
        $this->actingAs($client)->get(route('home'))->assertOk()->assertSee('Réservation à finaliser');
    }

    private function catalogue(): array
    {
        Setting::set('site_ouvert', '1');
        Setting::set('delai_paiement_min', '30');

        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $zone = Zone::query()->create(['nom' => 'Yopougon', 'prix_defaut' => 2500, 'ordre' => 1, 'actif' => true]);
        $vehicule = Vehicule::query()->create(['nom' => 'Sprinter', 'immatriculation' => 'T-1', 'capacite' => 18, 'actif' => true]);
        $evenement = Evenement::query()->create([
            'titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Plateau', 'ville' => 'Abidjan',
            'debut_at' => now()->addDays(3), 'statut' => 'publie',
        ]);
        $depart = Depart::query()->create([
            'evenement_id' => $evenement->id, 'vehicule_id' => $vehicule->id, 'depart_at' => now()->addDays(3)->setTime(18, 0),
            'places_total' => 18, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ouvert',
        ]);
        $depart->tarifs()->create(['zone_id' => $zone->id, 'prix' => 2500, 'actif' => true]);

        return [$client, $depart, $zone];
    }
}
