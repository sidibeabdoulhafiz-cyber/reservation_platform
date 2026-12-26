<?php

namespace Tests\Feature;

use App\Actions\Reservations\ChangerArret;
use App\Filament\Resources\ChangementsArret\Pages\ManageChangementsArret;
use App\Livewire\Controle\MesPassagers;
use App\Livewire\Reservations\Suivi;
use App\Models\Alerte;
use App\Models\ChangementArret;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ChangerRamassageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $koffi;

    private User $paul;

    private Depart $a;

    private Depart $b;

    private Reservation $r;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Mail::fake();
        $this->travelTo('2027-10-01 10:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->koffi = User::factory()->create(['name' => 'Koffi', 'role' => 'controleur', 'actif' => true]);
        $this->paul = User::factory()->create(['name' => 'Paul', 'role' => 'controleur', 'actif' => true]);
        // Car A : Abobo puis Cocody (même prix) et Plateau (plus cher). Car B : Bingerville.
        $this->a = $this->depart($this->koffi, 20, [['Abobo', 3500, '18:00', 'Mairie'], ['Cocody', 3500, '18:20', 'Pharmacie'], ['Plateau', 4000, '18:40', 'Gare']]);
        $this->b = $this->depart($this->paul, 3, [['Bingerville', 3500, '17:30', 'Carrefour']]);
        $this->r = $this->reserver('Awa Koné', 2);
    }

    private function depart(User $agent, int $places, array $arrets, string $date = '2027-10-02 18:00'): Depart
    {
        $e = Evenement::firstOrCreate(['slug' => 'concert'], ['titre' => 'Concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
        $v = Vehicule::create(['nom' => 'Car '.$arrets[0][0], 'capacite' => $places, 'actif' => true]);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'commune_depart' => $arrets[0][0], 'depart_at' => $date, 'places_total' => $places, 'places_reservees' => 0, 'max_par_commande' => 10, 'statut' => 'ouvert', 'controleur_id' => $agent->id]);
        foreach ($arrets as $i => [$nom, $prix, $heure, $point]) {
            $d->tarifs()->create(['zone_id' => $this->zone($nom), 'prix' => $prix, 'ordre' => $i + 1, 'actif' => true, 'heure_ramassage' => $heure, 'point_rdv' => $point]);
        }

        return $d;
    }

    private function zone(string $nom): int
    {
        return Zone::firstOrCreate(['nom' => $nom], ['slug' => strtolower($nom), 'ville' => 'Abidjan', 'actif' => true])->id;
    }

    private function reserver(string $nom, int $n, array $plus = [], ?Depart $d = null): Reservation
    {
        $d ??= $this->a;
        $u = User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true]);
        $r = Reservation::create($plus + ['ref' => 'CT'.strtoupper(uniqid()), 'user_id' => $u->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $d->tarifs->first()->zone_id, 'quantite' => $n, 'prix_unitaire' => 3500, 'montant' => 3500 * $n, 'statut' => 'payee']);
        for ($i = 1; $i <= $n; $i++) {
            $r->billets()->create(['numero' => 'TR'.strtoupper(uniqid()).$i, 'depart_id' => $d->id, 'siege' => $d->refresh()->places_reservees + $i, 'statut' => 'valide', 'nom_passager' => $nom.' '.$i]);
        }
        $d->update(['places_reservees' => $d->places_reservees + $n]);

        return $r;
    }

    private function point(Depart $d, string $zone): int
    {
        return (int) $d->tarifs()->where('zone_id', $this->zone($zone))->value('id');
    }

    private function demander(string $zone, ?Depart $d = null, ?Reservation $r = null): ChangementArret
    {
        $r ??= $this->r;

        return app(ChangerArret::class)->demander($r->fresh(), $this->point($d ?? $this->a, $zone), $r->user);
    }

    private function refuse(callable $f, string $texte): void
    {
        try {
            $f();
            $this->fail('Refus attendu : '.$texte);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($texte, $e->getMessage());
        }
    }

    public function test_le_client_demande_tout_le_monde_est_prevenu_et_rien_ne_change_avant_la_validation(): void
    {
        $this->actingAs($this->r->user)->get(route('reservations.show', $this->r))->assertOk()->assertSee('Changer de point de ramassage');
        $this->get(route('trajet'))->assertOk()->assertSee('Changer de point de ramassage');
        Livewire::test(Suivi::class, ['reservation' => $this->r])->set('choixRamassage', true)
            ->assertSee('Cocody')->assertSee('Même prix')->assertSee('1 000 FCFA de plus')->assertDontSee('Bingerville')
            ->set('nouveauPoint', $this->point($this->a, 'Cocody'))->call('demanderRamassage')->assertHasNoErrors()
            ->assertSee('Demande envoyée')->assertSee('Cocody · Pharmacie · 18h20');

        $this->assertSame([$this->a->id, $this->zone('Abobo')], [(int) $this->r->fresh()->depart_id, (int) $this->r->fresh()->zone_id]);
        foreach ([$this->admin, $this->koffi] as $u) {
            $this->assertDatabaseHas('alertes', ['user_id' => $u->id, 'titre' => 'Awa Koné demande un autre point de ramassage']);
        }
        Livewire::actingAs($this->koffi)->test(MesPassagers::class)->assertSee('Changements de ramassage')->assertSee('En attente');
        Livewire::actingAs($this->paul)->test(MesPassagers::class)->assertDontSee('Changements de ramassage');
        $this->actingAs($this->admin)->get('/admin/changements-arret')->assertOk()->assertSee('Cocody');
    }

    public function test_l_equipe_valide_le_nouvel_arret_du_meme_car(): void
    {
        $numeros = $this->r->billets()->orderBy('id')->pluck('numero')->all();
        $c = $this->demander('Cocody');
        Livewire::actingAs($this->admin)->test(ManageChangementsArret::class)->callTableAction('valider', $c)->assertHasNoTableActionErrors();

        $r = $this->r->fresh();
        $this->assertSame([$this->a->id, $this->zone('Cocody'), 7000], [(int) $r->depart_id, (int) $r->zone_id, (int) $r->montant]);
        $this->assertSame([2, 0], [$this->a->fresh()->places_reservees, $this->b->fresh()->places_reservees]);
        $this->assertSame($numeros, $r->billets()->orderBy('id')->pluck('numero')->all(), 'mêmes QR codes');
        $this->assertDatabaseHas('alertes', ['user_id' => $r->user_id, 'titre' => 'Votre nouveau point de ramassage']);
        $this->assertDatabaseHas('alertes', ['user_id' => $this->koffi->id, 'titre' => 'Awa Koné change de point de ramassage']);
        Livewire::actingAs($this->koffi)->test(MesPassagers::class)->assertSee('Validé')->assertSee('(avant : Abobo)')->assertSee('Awa Koné 1');
        $this->actingAs($this->admin)->get('/admin/reservations')->assertOk()->assertSee('(avant : Abobo)');
        $this->refuse(fn () => app(ChangerArret::class)->valider($c, $this->admin), 'n’est plus en attente');
    }

    public function test_refus_de_l_equipe_et_retrait_par_le_client(): void
    {
        $c = $this->demander('Cocody');
        Livewire::actingAs($this->admin)->test(ManageChangementsArret::class)->callTableAction('refuser', $c, ['motif' => 'Le car ne s’arrête plus là'])->assertHasNoTableActionErrors();
        $this->assertSame('refuse', $c->fresh()->statut);
        $this->assertSame($this->zone('Abobo'), (int) $this->r->fresh()->zone_id);
        $this->assertStringContainsString('Le car ne s’arrête plus là. Vous montez toujours à Abobo', Alerte::where('user_id', $this->r->user_id)->latest('id')->value('texte'));

        $c = $this->demander('Cocody');
        Livewire::actingAs($this->r->user)->test(Suivi::class, ['reservation' => $this->r])->call('retirerDemandeRamassage')->assertDontSee('Demande envoyée');
        $this->assertSame('retire', $c->fresh()->statut);
        $this->refuse(fn () => app(ChangerArret::class)->valider($c, $this->admin), 'n’est plus en attente');
    }

    public function test_l_argent_n_est_jamais_modifie_pour_un_client_qui_a_paye(): void
    {
        $c = $this->demander('Plateau');
        $this->assertSame(1000, $c->difference);
        app(ChangerArret::class)->valider($c, $this->admin);
        $this->assertSame([7000, 3500], [(int) $this->r->fresh()->montant, (int) $this->r->fresh()->prix_unitaire]);
        $this->assertFalse((bool) $this->r->fresh()->remboursement_a_faire);

        $j = $this->reserver('Jour J', 2, ['statut' => 'a_payer', 'jour_j_at' => now(), 'prix_unitaire' => 3000, 'prix_initial' => 3500, 'montant' => 6000]);
        app(ChangerArret::class)->valider($this->demander('Plateau', null, $j), $this->admin);
        $this->assertSame([7000, 3500, 4000], [(int) $j->fresh()->montant, (int) $j->fresh()->prix_unitaire, (int) $j->fresh()->prix_initial]);
        $this->assertStringContainsString('à payer à la montée : 7 000 FCFA', Alerte::where('user_id', $j->user_id)->latest('id')->value('texte'));

        $p = $this->reserver('Paie en ligne', 1, ['statut' => 'a_payer', 'jour_j_at' => now(), 'saspay_session_id' => 'cs_1', 'checkout_url' => 'https://x.test']);
        $c = $this->demander('Plateau', null, $p);
        $this->refuse(fn () => app(ChangerArret::class)->valider($c, $this->admin), 'page de paiement ouverte');
        $this->assertSame(3500, (int) $p->fresh()->montant);
    }

    public function test_deja_paye_supplement_avant_validation_et_pas_de_remboursement(): void
    {
        $page = Livewire::actingAs($this->r->user)->test(Suivi::class, ['reservation' => $this->r])->set('choixRamassage', true)->set('nouveauPoint', $this->point($this->a, 'Plateau'));
        $page->assertSee('Vous réglez 1 000 FCFA de supplément avec l’équipe avant la validation.');
        $plus = $this->demander('Plateau');
        $action = Livewire::actingAs($this->admin)->test(ManageChangementsArret::class)->mountTableAction('valider', $plus)->instance()->getMountedAction();
        $this->assertStringContainsString('encaissez d’abord le supplément de 1 000 FCFA', (string) $action->getModalDescription());
        $this->assertSame('Supplément reçu, valider', $action->getModalSubmitActionLabel());

        $r = $this->reserver('Mariam', 1, ['zone_id' => $this->zone('Plateau'), 'prix_unitaire' => 4000, 'montant' => 4000]);
        $moins = $this->demander('Cocody', null, $r);
        $this->assertSame(-500, $moins->difference);
        app(ChangerArret::class)->valider($moins, $this->admin);
        $this->assertSame([4000, false], [(int) $r->fresh()->montant, (bool) $r->fresh()->remboursement_a_faire]);
        $this->assertStringContainsString('n’est pas remboursée', Alerte::where('user_id', $r->user_id)->latest('id')->value('texte'));
    }

    public function test_seulement_le_trajet_de_son_car_et_au_plus_tard_la_veille(): void
    {
        $this->refuse(fn () => $this->demander('Bingerville', $this->b), 'n’est plus disponible');
        $etranger = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->assertThrows(fn () => app(ChangerArret::class)->demander($this->r->fresh(), $this->point($this->a, 'Cocody'), $etranger), \Symfony\Component\HttpKernel\Exception\HttpException::class);

        $this->travelTo('2027-10-01 23:59:30');
        $c = $this->demander('Cocody');
        $this->assertThrows(fn () => app(ChangerArret::class)->valider($c, $this->koffi), \Symfony\Component\HttpKernel\Exception\HttpException::class);

        // Le jour du départ : plus de demande, mais l'équipe peut encore répondre à celle de la veille.
        $this->travelTo('2027-10-02 00:00:00');
        $this->refuse(fn () => $this->demander('Plateau'), 'au plus tard la veille');
        $this->actingAs($this->r->user)->get(route('trajet'))->assertOk()->assertDontSee('Changer de point de ramassage');
        app(ChangerArret::class)->valider($c, $this->admin);
        $this->assertSame($this->zone('Cocody'), (int) $this->r->fresh()->zone_id);
    }

    public function test_arret_ferme_ou_billet_deja_controle(): void
    {
        $c = $this->demander('Cocody');
        $this->a->tarifs()->where('zone_id', $this->zone('Cocody'))->update(['actif' => false]);
        $this->refuse(fn () => app(ChangerArret::class)->valider($c, $this->admin), 'l’arrêt est fermé');
        $this->r->billets()->first()->update(['aller_scanne_at' => now()]);
        $this->refuse(fn () => $this->demander('Plateau'), 'déjà contrôlé');
    }

    public function test_double_appui_et_nouvelle_demande(): void
    {
        $un = $this->demander('Cocody');
        $this->assertTrue($un->is($this->demander('Cocody')));
        $this->assertSame(1, Alerte::where('user_id', $this->admin->id)->count());
        $deux = $this->demander('Plateau');
        $this->assertSame(['retire', 'demande'], [$un->fresh()->statut, $deux->fresh()->statut]);
        $this->assertSame(1, ChangementArret::aDecider()->count());
        foreach (['Cocody', 'Plateau', 'Cocody', 'Plateau'] as $z) {
            $this->demander($z);
        }
        $this->refuse(fn () => $this->demander('Cocody'), 'plusieurs demandes');
    }
}
