<?php

namespace Tests\Feature;

use App\Filament\Resources\Evenements\Pages\EditEvenement;
use App\Filament\Resources\Evenements\Pages\ListEvenements;
use App\Livewire\Reservations\Create;
use App\Models\Depart;
use App\Models\Diapositive;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Lot 28 — Événements privés : invisibles sur le site, réservables seulement avec le lien (et le code s'il y en a un). */
class Lot28EvenementsPrivesTest extends TestCase
{
    use RefreshDatabase;

    private Evenement $prive;

    private Evenement $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->public = $this->evt('Concert public', 'public');
        $this->prive = $this->evt('Concert secret', 'prive');
    }

    private function evt(string $titre, string $visibilite): Evenement
    {
        $e = Evenement::create(['titre' => $titre, 'slug' => \Illuminate\Support\Str::slug($titre), 'lieu' => 'Sofitel', 'ville' => 'Abidjan',
            'debut_at' => now()->addDays(10)->setTime(20, 0), 'statut' => 'publie', 'visibilite' => $visibilite]);
        $z = Zone::firstOrCreate(['nom' => 'Riviera 2'], ['prix_defaut' => 3000, 'actif' => true]);
        $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Cocody', 'depart_at' => now()->addDays(10)->setTime(17, 0), 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => 0, 'principal' => true, 'prix' => 3000, 'actif' => true]);

        return $e;
    }

    public function test_jeton_long_genere_automatiquement_et_cache(): void
    {
        $this->assertSame(32, strlen($this->prive->jeton_acces));
        $this->assertNull($this->public->jeton_acces);
        $this->assertArrayNotHasKey('jeton_acces', $this->prive->toArray());
        $this->assertStringContainsString('/evenements/acces/'.$this->prive->jeton_acces, $this->prive->urlPublique());
    }

    public function test_invisible_partout_sur_le_site(): void
    {
        Diapositive::create(['type' => 'evenement', 'evenement_id' => $this->prive->id, 'ordre' => 1]);

        $this->get('/')->assertOk()->assertSee('Concert public')->assertDontSee('Concert secret');
        $this->get('/?q=secret')->assertOk()->assertDontSee('Concert secret');
        Livewire::test(\App\Livewire\Evenements\Catalogue::class)->set('q', 'secret')->assertDontSee('Concert secret');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('concert-secret')->assertDontSee($this->prive->jeton_acces);
        $this->assertSame(0, Diapositive::visibles()->count());
        // Même en devinant l'adresse publique : introuvable.
        $this->get('/evenements/concert-secret')->assertNotFound();
        $this->get('/robots.txt')->assertSee('Disallow: /evenements/acces/');
    }

    public function test_le_lien_ouvre_la_page_de_reservation_non_indexee(): void
    {
        $this->get('/evenements/acces/'.$this->prive->jeton_acces)->assertOk()
            ->assertSee('Concert secret')->assertSee('Événement privé')
            ->assertSee('noindex, nofollow', false)
            ->assertDontSee('"@type":"Event"', false);
        $this->get('/evenements/acces/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_lien_desactive_expire_ou_regenere_ne_marche_plus(): void
    {
        $ancien = $this->prive->jeton_acces;
        $this->prive->update(['lien_actif' => false]);
        $this->get('/evenements/acces/'.$ancien)->assertNotFound();

        $this->prive->update(['lien_actif' => true, 'lien_expire_at' => now()->subMinute()]);
        $this->get('/evenements/acces/'.$ancien)->assertNotFound();

        $this->prive->update(['lien_expire_at' => null]);
        $this->prive->regenererLien();
        $this->get('/evenements/acces/'.$ancien)->assertNotFound();
        $this->get('/evenements/acces/'.$this->prive->fresh()->jeton_acces)->assertOk();
    }

    public function test_code_d_acces_facultatif(): void
    {
        $this->prive->update(['code_acces' => 'VIP2026']);
        $this->assertNotSame('VIP2026', \DB::table('evenements')->where('id', $this->prive->id)->value('code_acces'));   // chiffré en base

        $c = Livewire::test(Create::class, ['jeton' => $this->prive->jeton_acces])
            ->assertSet('verrouille', true)->assertSee('Code d’accès')->assertDontSee('Où montez-vous');
        $c->set('code', 'mauvais')->call('verifierCode')->assertHasErrors(['code']);
        $c->set('code', 'vip2026')->call('verifierCode')->assertHasNoErrors()->assertSet('verrouille', false)->assertSee('Où montez-vous');
    }

    public function test_reservation_par_le_lien_et_jamais_depuis_une_autre_page(): void
    {
        $user = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($user);
        $departPrive = $this->prive->departs()->first();
        $zone = Zone::first();

        Livewire::test(Create::class, ['jeton' => $this->prive->jeton_acces])
            ->call('choisirArret', $zone->id)->call('reserve')->assertHasNoErrors()->assertRedirect();
        $this->assertSame($departPrive->id, Reservation::first()->depart_id);

        // Depuis la page d'un événement public, on ne peut pas forcer un départ de l'événement privé :
        // la page remet son propre départ, et le serveur refuse un départ d'un autre événement.
        $autre = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($autre);
        Livewire::test(Create::class, ['evenement' => $this->public])
            ->set('depart_id', $departPrive->id)->set('zone_id', $zone->id)->call('reserve');
        $this->assertNotSame($departPrive->id, Reservation::where('user_id', $autre->id)->value('depart_id'));
        try {
            app(\App\Actions\Reservations\CreateReservation::class)->handle($autre, ['type' => 'transport', 'evenement_id' => $this->public->id, 'depart_id' => $departPrive->id, 'zone_id' => $zone->id, 'quantite' => 1]);
            $this->fail('Le départ privé ne doit pas être réservable depuis un autre événement.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('depart_id', $e->errors());
        }
        $this->actingAs($user);

        // Lien désactivé pendant que la page est ouverte : la réservation est refusée.
        $page = Livewire::test(Create::class, ['jeton' => $this->prive->jeton_acces]);
        $this->prive->update(['lien_actif' => false]);
        $page->call('reserve')->assertForbidden();
    }

    public function test_administration_badge_filtre_et_actions_du_lien(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));

        Livewire::test(ListEvenements::class)
            ->assertSee('Privé')
            ->filterTable('visibilite', 'prive')->assertCanSeeTableRecords([$this->prive])->assertCanNotSeeTableRecords([$this->public]);

        $ancien = $this->prive->jeton_acces;
        Livewire::test(EditEvenement::class, ['record' => $this->prive->getRouteKey()])
            ->assertSee($this->prive->urlPublique())
            ->callAction('regenererLien');
        $this->assertNotSame($ancien, $this->prive->fresh()->jeton_acces);

        Livewire::test(EditEvenement::class, ['record' => $this->prive->getRouteKey()])->callAction('desactiverLien');
        $this->assertFalse($this->prive->fresh()->lien_actif);

        // Passer un événement public en privé lui crée un lien.
        Livewire::test(EditEvenement::class, ['record' => $this->public->getRouteKey()])
            ->fillForm(['visibilite' => 'prive'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(32, strlen($this->public->fresh()->jeton_acces));
    }
}
