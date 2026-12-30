<?php

namespace Tests\Feature;

use App\Actions\Departs\EvaluerSeuil;
use App\Actions\Departs\FusionnerDeparts;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\LeverAnnulation;
use App\Actions\Reservations\MarquerRembourse;
use App\Actions\Reservations\ScanBillet;
use App\Filament\Widgets\Remboursements;
use App\Mail\RepriseVoyage;
use App\Models\Billet;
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
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Lot50AnnulationsLeveesTest extends TestCase
{
    use RefreshDatabase;

    private Evenement $evt;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-10-01 20:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->evt = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
    }

    /** Départ payé puis annulé, comme en production. @return array{0: Depart, 1: Reservation} */
    private function annule(string $commune = 'Abobo', int $personnes = 2, string $heure = '18:00', int $places = 20): array
    {
        $z = Zone::firstOrCreate(['nom' => $commune], ['slug' => str($commune)->slug(), 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car '.$commune, 'capacite' => $places, 'actif' => true]);
        $d = Depart::create(['evenement_id' => $this->evt->id, 'vehicule_id' => $v->id, 'commune_depart' => $commune, 'depart_at' => '2027-10-02 '.$heure, 'places_total' => $places, 'places_reservees' => $personnes, 'max_par_commande' => 10, 'statut' => 'ouvert']);
        $d->tarifs()->create(['zone_id' => $z->id, 'prix' => 3500, 'ordre' => 1, 'actif' => true, 'heure_ramassage' => $heure, 'point_rdv' => 'Mairie '.$commune]);
        $r = $this->resa($d, $z->id, $personnes);
        $this->assertTrue(app(EvaluerSeuil::class)->annuler($d, $this->admin));

        return [$d->fresh(), $r->fresh()];
    }

    private function resa(Depart $d, int $zone, int $n): Reservation
    {
        $client = User::factory()->create(['tel' => '0700000001']);
        $r = Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => $client->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $zone, 'quantite' => $n, 'prix_unitaire' => 3500, 'montant' => 3500 * $n, 'statut' => 'payee']);
        foreach (range(1, $n) as $i) {
            $r->billets()->create(['numero' => 'T'.strtoupper(uniqid()).$i, 'depart_id' => $d->id, 'siege' => $i, 'statut' => 'valide']);
        }

        return $r;
    }

    private function scan(Reservation $r): string
    {
        return app(ScanBillet::class)->handle($r->billets()->first()->numero, $this->admin, 'aller', $r->fresh()->depart_id)['statut'];
    }

    public function test_exemple_de_l_email_sans_prevenir_le_client(): void
    {
        [$d, $r] = $this->annule();
        $page = Livewire::actingAs($this->admin)->test(Remboursements::class);
        $page->mountAction('lever')->callMountedAction(['exemple' => true])->assertActionMounted('lever')->unmountAction();
        $page->mountAction('leverUn', ['r' => $r->id])->callMountedAction(['exemple' => true]);
        Mail::assertSent(\App\Mail\RepriseVoyage::class, 2);
        Mail::assertNotSent(\App\Mail\RepriseVoyage::class, fn ($m) => $m->hasTo($r->user->email));
        $this->assertNull($r->fresh()->reprise_proposee_at);
        $this->assertSame($d->statut, $d->fresh()->statut);
        // Le vrai bouton marche toujours, depuis la même fenêtre.
        $page->callMountedAction()->assertHasNoErrors();
        Mail::assertSent(\App\Mail\RepriseVoyage::class, fn ($m) => $m->hasTo($r->user->email));
        $this->assertNotNull($r->fresh()->reprise_proposee_at);
    }

    public function test_du_bouton_au_scan_avec_les_memes_qr_codes(): void
    {
        [$d, $r] = $this->annule();
        $qr = $r->billets()->pluck('numero')->all();
        $this->travelTo('2027-10-02 17:30');
        $this->assertSame('annule', $this->scan($r));

        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('Annuler les annulations')->assertSee('Voyage maintenu, rien à rembourser')
            ->mountAction('lever')->assertActionDataSet(['clients' => [$r->id]])->callMountedAction()->assertHasNoErrors()
            ->assertSee('attend sa confirmation')->assertSee('2 personnes en attente de confirmation')->assertDontSee('paiement le jour J')->assertSee('wa.me/2250700000001', false);

        $r->refresh();
        $this->assertTrue($r->enReprise());
        $this->assertSame(['ouvert', 2], [$d->fresh()->statut, $d->fresh()->places_reservees]);
        Mail::assertSent(RepriseVoyage::class, fn ($m) => $m->hasTo($r->user->email) && str_contains($h = $m->render(), 'Mairie Abobo') && str_contains($h, '/reprise/'.$r->id) && str_contains($h, '18h00'));
        // Pas encore confirmé : le QR reste refusé, avec la vraie raison.
        $this->assertSame('annule', $this->scan($r));

        auth()->logout();
        $lien = $r->lienReprise();
        $this->get($lien)->assertOk()->assertSee('Oui, je viens');
        $this->assertTrue($r->fresh()->enReprise(), 'Ouvrir le lien ne confirme rien.');
        $this->post($lien, ['reponse' => 'oui'])->assertRedirect($lien);
        $this->post($lien, ['reponse' => 'oui'])->assertRedirect($lien);
        $this->get($lien)->assertSee('bon voyage')->assertSee('Ouvrir le billet 2');

        $r->refresh();
        $this->assertSame(['payee', false, 'oui', $d->id], [$r->statut->value, $r->remboursement_a_faire, $r->reprise_reponse, $r->depart_id]);
        $this->assertSame($qr, $r->billets()->pluck('numero')->all());
        $this->assertSame(2, $d->fresh()->places_reservees);
        $this->assertSame([1, 2], $r->billets()->orderBy('siege')->pluck('siege')->map(fn ($s) => (int) $s)->all());
        $this->assertSame('valide', $this->scan($r));
    }

    public function test_reactiver_un_client_au_telephone_sans_attendre(): void
    {
        [$d, $r] = $this->annule();
        Livewire::actingAs($this->admin)->test(Remboursements::class)->callAction('reactiver', arguments: ['r' => $r->id])->assertHasNoErrors();
        $this->travelTo('2027-10-02 17:30');
        $this->assertSame('valide', $this->scan($r));
        $this->assertSame(2, $d->fresh()->places_reservees);
        $this->assertFalse(app(MarquerRembourse::class)->handle($r->fresh(), $this->admin), 'Un client réactivé ne peut plus être remboursé par erreur.');
    }

    public function test_le_client_refuse_puis_change_d_avis(): void
    {
        [$d, $r] = $this->annule();
        app(LeverAnnulation::class)->proposer([$r->id], $this->admin);
        $lien = $r->fresh()->lienReprise();
        $this->post($lien, ['reponse' => 'non']);
        $this->assertSame([0, 'non', true], [$d->fresh()->places_reservees, $r->fresh()->reprise_reponse, $r->fresh()->remboursement_a_faire]);
        $this->get($lien)->assertSee('vous serez remboursé')->assertSee('7 000');
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('préfère être remboursé');
        $this->post($lien, ['reponse' => 'oui']);
        $this->assertSame([2, 'payee'], [$d->fresh()->places_reservees, $r->fresh()->statut->value]);
    }

    public function test_rembourse_ou_annule_de_nouveau_libere_les_places_une_seule_fois(): void
    {
        [$d, $r] = $this->annule();
        [$d2, $r2] = $this->annule('Yopougon');
        app(LeverAnnulation::class)->proposer([$r->id, $r2->id], $this->admin);
        app(LeverAnnulation::class)->proposer([$r->id], $this->admin);   // rappel : places comptées une seule fois
        $this->assertSame(2, $d->fresh()->places_reservees);

        $this->assertTrue(app(MarquerRembourse::class)->handle($r->fresh(), $this->admin));
        $this->assertSame(0, $d->fresh()->places_reservees);
        $this->assertSame('rembourse', app(LeverAnnulation::class)->confirmer($r));
        $this->assertSame('annulee', $r->fresh()->statut->value);

        $this->assertTrue(app(EvaluerSeuil::class)->annuler($d2, $this->admin));
        $this->assertSame([0, 'annule'], [$d2->fresh()->places_reservees, $d2->fresh()->statut]);
        $this->assertTrue($r2->fresh()->remboursement_a_faire);
        $this->assertSame('indisponible', app(LeverAnnulation::class)->confirmer($r2), 'Un ancien lien ne rouvre pas un départ annulé.');
    }

    public function test_un_client_en_attente_suit_le_regroupement_et_garde_son_arret(): void
    {
        [$d1, $r1] = $this->annule('Abobo', 3, '17:00');
        [$d2, $r2] = $this->annule('Yopougon', 2, '18:00');
        app(LeverAnnulation::class)->proposer([$r1->id, $r2->id], $this->admin);
        app(LeverAnnulation::class)->confirmer($r2);
        app(FusionnerDeparts::class)->handle([$d1->id, $d2->id], $d2->id, [$r1->zone_id => '17:00', $r2->zone_id => '18:00'], $this->admin);

        $this->assertSame(5, $d2->fresh()->places_reservees);
        $this->get($r1->fresh()->lienReprise())->assertSee('Mairie Abobo')->assertSee('Car Yopougon');
        $this->assertSame('ok', app(LeverAnnulation::class)->confirmer($r1));
        $this->assertSame([5, $d2->id], [$d2->fresh()->places_reservees, $r1->fresh()->depart_id]);
        $this->assertSame(5, Billet::where('depart_id', $d2->id)->where('statut', 'valide')->distinct()->count('siege'));
        $this->travelTo('2027-10-02 16:30');
        $this->assertSame('valide', $this->scan($r1));
    }

    public function test_les_autres_reservations_ne_sont_jamais_touchees(): void
    {
        [$d, $r] = $this->annule();
        // Déjà remboursée, voyage passé : jamais proposées. Annulée une par une : seulement si l'administrateur la choisit.
        Billet::query()->update(['siege' => null]);
        $seule = $this->resa($d, $r->zone_id, 1);
        app(CancelReservation::class)->handle($seule, $this->admin);
        [, $rendue] = $this->annule('Cocody');
        app(MarquerRembourse::class)->handle($rendue, $this->admin);
        [, $passe] = $this->annule('Adjamé', 1, '09:00');
        $this->travelTo('2027-10-02 10:00');
        $this->assertSame([$r->id], LeverAnnulation::possibles(false)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$r->id, $seule->id], LeverAnnulation::possibles()->pluck('id')->all());
        Livewire::actingAs($this->admin)->test(Remboursements::class)->mountAction('lever')->assertActionDataSet(['clients' => [$r->id]])->assertMountedActionModalSee('annulé à part');
        auth()->logout();
        $this->assertSame('passe', app(LeverAnnulation::class)->confirmer($passe, $this->admin));

        $avant = Reservation::orderBy('id')->get()->toArray();
        try {
            app(LeverAnnulation::class)->proposer([$r->id, $rendue->id], $this->admin);
            $this->fail('Un client déjà remboursé doit bloquer.');
        } catch (ValidationException) {
        }
        $this->assertSame($avant, Reservation::orderBy('id')->get()->toArray());
        $this->assertSame('indisponible', app(LeverAnnulation::class)->confirmer($r), 'Sans proposition, un client ne peut pas se réactiver.');
        $this->get('/reprise/'.$r->id)->assertForbidden();
        $this->post('/reprise/'.$r->id, ['reponse' => 'oui'])->assertForbidden();
        $this->expectException(HttpException::class);
        app(LeverAnnulation::class)->proposer([$r->id], $r->user);
    }

    public function test_annuler_l_annulation_d_une_seule_personne(): void
    {
        [$d, $r] = $this->annule();
        Billet::query()->update(['siege' => null]);
        $seule = $this->resa($d, $r->zone_id, 1);
        app(CancelReservation::class)->handle($seule, $this->admin);
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('Annuler son annulation')
            ->callAction('leverUn', arguments: ['r' => $seule->id])->assertHasNoErrors()->assertSee('Renvoyer l’e-mail');
        auth()->logout();

        Mail::assertSent(RepriseVoyage::class, 1);
        Mail::assertSent(RepriseVoyage::class, fn ($m) => $m->hasTo($seule->user->email));
        $this->assertFalse($r->fresh()->enReprise());
        $this->assertSame(['ouvert', 1], [$d->fresh()->statut, $d->fresh()->places_reservees]);
        $lien = $seule->fresh()->lienReprise();
        $this->post($lien, ['reponse' => 'oui']);
        $this->assertSame(['payee', 'annulee'], [$seule->fresh()->statut->value, $r->fresh()->statut->value]);

        // Annulée de nouveau : l'ancien lien ne permet pas au client de se réactiver seul.
        app(CancelReservation::class)->handle($seule->fresh(), $this->admin);
        $this->post($lien, ['reponse' => 'oui']);
        $this->assertSame(['annulee', 0], [$seule->fresh()->statut->value, $d->fresh()->places_reservees]);
    }

    public function test_page_remboursements_dans_le_menu(): void
    {
        $this->annule();
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('/admin/remboursements', false);
        $this->get('/admin/remboursements')->assertOk()->assertSee(['Annulations et remboursements', 'Annuler les annulations', 'Annuler son annulation', 'Personnes annulées, pas encore remboursées']);
        $this->actingAs(User::factory()->create(['role' => 'controleur', 'actif' => true]))->get('/admin/remboursements')->assertForbidden();
    }

    public function test_l_equipe_voit_et_recoit_chaque_reponse(): void
    {
        \App\Models\Setting::set('email_reception', 'equipe@cotatrans.test');
        [, $oui] = $this->annule('Abobo', 3);
        [, $non] = $this->annule('Yopougon', 2);
        [, $muet] = $this->annule('Cocody', 1);
        [, $tel] = $this->annule('Adjamé', 4);
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertDontSee('Réponses des clients');
        $action = app(LeverAnnulation::class);
        $action->proposer([$oui->id, $non->id, $muet->id], $this->admin);
        $action->confirmer($tel, $this->admin);
        auth()->logout();
        Mail::assertNotSent(\App\Mail\ReponseReprise::class);   // rien quand c'est l'administrateur lui-même

        $this->post($oui->fresh()->lienReprise(), ['reponse' => 'oui']);
        $this->post($oui->fresh()->lienReprise(), ['reponse' => 'oui']);
        $this->post($non->fresh()->lienReprise(), ['reponse' => 'non']);
        Mail::assertSent(\App\Mail\ReponseReprise::class, 2);
        Mail::assertSent(\App\Mail\ReponseReprise::class, fn ($m) => $m->hasTo('equipe@cotatrans.test') && str_contains($m->titre, 'a confirmé') && str_contains($m->render(), '7 confirmée(s), 3 en attente, 0 refusée(s)'));
        $this->assertSame(2, \App\Models\Alerte::where('user_id', $this->admin->id)->where('url', url('/admin/remboursements'))->count());

        $this->assertSame(['oui' => 7, 'attente' => 1, 'non' => 2], \App\Support\SuiviReprises::bilan());
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee(['Réponses des clients', 'A confirmé le 01/10 à 20h00', 'pas encore de réponse', 'Préfère être remboursé, réponse du']);
        app(MarquerRembourse::class)->handle($non->fresh(), $this->admin);
        Livewire::test(Remboursements::class)->assertSee('Remboursé le 01/10');
        $this->travelTo('2027-10-04 20:00');
        $this->assertCount(0, \App\Support\SuiviReprises::lignes());
    }

    public function test_depart_deja_rempli_par_d_autres(): void
    {
        [$d, $r] = $this->annule('Abobo', 3, '18:00', 4);
        $d->forceFill(['statut' => 'ouvert', 'places_reservees' => 2])->saveQuietly();
        try {
            app(LeverAnnulation::class)->proposer([$r->id], $this->admin);
            $this->fail('Pas assez de places.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('assez de places', $e->getMessage());
        }
        $this->assertSame('indisponible', app(LeverAnnulation::class)->confirmer($r, $this->admin));
        $this->assertSame([2, 'annulee'], [$d->fresh()->places_reservees, $r->fresh()->statut->value]);
        Mail::assertNotSent(RepriseVoyage::class);
    }
}
