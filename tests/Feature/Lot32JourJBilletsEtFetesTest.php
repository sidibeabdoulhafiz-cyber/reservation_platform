<?php

namespace Tests\Feature;

use App\Actions\Departs\EvaluerSeuil;
use App\Support\Fetes;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ChoisirJourJ;
use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\EncaisserJourJ;
use App\Actions\Reservations\ScanBillet;
use App\Actions\Reservations\SubmitPaymentProof;
use App\Actions\Reservations\ValidatePayment;
use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Filament\Pages\Settings;
use App\Livewire\Controle\Scanner;
use App\Livewire\Reservations\Suivi;
use App\Mail\BilletsConfirmes;
use App\Mail\DepartAnnule;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Lot32JourJBilletsEtFetesTest extends TestCase
{
    use RefreshDatabase;

    private Depart $depart;

    private User $client;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->client = User::factory()->create(['role' => 'client', 'actif' => true, 'name' => 'Awa Client']);
        $this->agent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
    }

    private function reserver(int $places = 2, int $total = 20): Reservation
    {
        if (! isset($this->depart)) {
            $v = Vehicule::create(['nom' => 'Car', 'capacite' => $total, 'actif' => true]);
            $z = Zone::create(['nom' => 'Adjamé', 'slug' => 'adjame', 'ville' => 'Abidjan', 'actif' => true]);
            $e = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Parc', 'ville' => 'Abidjan', 'debut_at' => now()->addHours(8), 'statut' => 'publie']);
            $this->depart = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'nom' => 'Abobo', 'depart_at' => now()->addHours(5), 'retour_at' => now()->addHours(14), 'places_total' => $total, 'places_reservees' => 0, 'max_par_commande' => 12, 'statut' => 'ouvert']);
            $this->depart->tarifs()->create(['zone_id' => $z->id, 'prix' => 5000, 'ordre' => 1]);
        }

        return app(CreateReservation::class)->handle($this->client, ['type' => 'transport', 'depart_id' => $this->depart->id, 'zone_id' => $this->depart->tarifs()->first()->zone_id, 'quantite' => $places]);
    }

    private function jourJ(int $places = 2): Reservation
    {
        return app(ChoisirJourJ::class)->handle($this->reserver($places), $this->client);
    }

    public function test_le_client_choisit_le_jour_j_garde_ses_places_et_recoit_ses_billets(): void
    {
        $r = $this->reserver(3);
        Livewire::actingAs($this->client)->test(Suivi::class, ['reservation' => $r])
            ->assertSee('Payer le jour J')->assertSee('Comment voulez-vous payer')
            ->call('choisirJourJ')->assertHasNoErrors()
            ->assertSee('15 000 FCFA à payer à la montée')->assertSee('Billet', false);

        $r->refresh();
        $this->assertSame(ReservationStatus::APayer, $r->statut);
        $this->assertSame([1, 2, 3], $r->billets->pluck('siege')->all());
        Mail::assertSent(BilletsConfirmes::class, fn ($m) => str_contains($m->render(), 'À payer à la montée'));

        // Les 30 minutes passées, la place est toujours gardée.
        $this->travel(2)->hours();
        $this->artisan('reservations:expirer');
        $this->assertSame(ReservationStatus::APayer, $r->fresh()->statut);
        $this->assertSame(3, $this->depart->fresh()->places_reservees);
        $this->actingAs($this->client)->get(route('reservations.index'))->assertOk()->assertSee('à payer à la montée')->assertDontSee('À faire maintenant');
        $this->actingAs($this->client)->get(route('trajet'))->assertOk()->assertSee('Adjamé');
    }

    public function test_pas_de_montee_avant_encaissement_puis_reservation_payee(): void
    {
        $r = $this->jourJ();
        [$b1, $b2] = $r->billets->all();

        $page = Livewire::actingAs($this->agent)->test(Scanner::class)->set('departId', $this->depart->id)
            ->set('numero', $b1->numero)->call('verifier')
            ->assertSet('statut', 'a_encaisser')->assertSee('Encaisser 10 000 FCFA');
        $this->assertNull($b1->fresh()->aller_scanne_at);

        $page->call('encaisser', 'especes')->assertHasNoErrors()->assertSet('statut', 'valide')->assertSet('aEncaisser', null);
        $r->refresh();
        $this->assertSame(ReservationStatus::Payee, $r->statut);
        $this->assertNotNull($b1->fresh()->aller_scanne_at);
        $this->assertSame(2, $r->billets()->count());   // mêmes QR codes, pas de doublon
        $p = $r->paiements()->sole();
        $this->assertSame(['jour_j_especes', $this->agent->id, 10000], [$p->fournisseur, $p->verifie_par, $p->montant_declare]);

        // Le deuxième passager monte sans repayer, et on ne peut pas encaisser deux fois.
        $this->assertSame('valide', app(ScanBillet::class)->handle($b2->numero, $this->agent, 'aller', $this->depart->id)['statut']);
        $this->expectException(ValidationException::class);
        app(EncaisserJourJ::class)->handle($r, $this->agent, 'especes');
    }

    public function test_un_client_ne_peut_pas_encaisser(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(EncaisserJourJ::class)->handle($this->jourJ(), $this->client, 'especes');
    }

    public function test_payer_en_avance_garde_les_memes_billets(): void
    {
        Storage::fake('local');
        $r = $this->jourJ();
        $avant = $r->billets->pluck('numero')->all();
        $p = app(SubmitPaymentProof::class)->handle($r, 10000, 'T_JOURJ0001', UploadedFile::fake()->image('r.jpg'));
        app(ValidatePayment::class)->handle($p, User::factory()->create(['role' => 'admin']));

        $this->assertSame(ReservationStatus::Payee, $r->fresh()->statut);
        $this->assertSame($avant, $r->billets()->pluck('numero')->all());
    }

    public function test_saspay_ne_raccourcit_pas_une_reservation_jour_j(): void
    {
        config(['cotatrans.saspay.cle' => 'sk_test_x']);
        Http::fake(['*/checkout-sessions/' => Http::response(['id' => 's1', 'checkout_url' => 'https://pay.test/s1'])]);
        $r = $this->jourJ();
        $fin = $r->expire_at;
        app(\App\Services\SasPay::class)->creerSession($r);
        $this->assertTrue($fin->equalTo($r->fresh()->expire_at));
    }

    public function test_annulation_et_fin_du_voyage_liberent_places_et_sieges(): void
    {
        $r = $this->jourJ();
        app(CancelReservation::class)->handle($r, $this->client);
        $this->assertSame(0, $this->depart->fresh()->places_reservees);
        $this->assertSame(2, $r->billets()->where('statut', BilletStatus::Annule->value)->whereNull('siege')->count());

        $r2 = $this->jourJ();
        $this->assertSame([1, 2], $r2->billets->pluck('siege')->all());
        $this->travel(40)->hours();
        $this->artisan('reservations:expirer');
        $this->assertSame(ReservationStatus::Expiree, $r2->fresh()->statut);
        $this->assertSame(0, $r2->billets()->where('statut', BilletStatus::Valide->value)->count());
    }

    public function test_limite_de_places_et_reglage(): void
    {
        Setting::set('jour_j_places_max', '3');
        $this->jourJ(2);
        $this->travel(1)->minutes();   // au-delà de l’anti double clic (20 s)
        $r = $this->reserver(2);
        Livewire::actingAs($this->client)->test(Suivi::class, ['reservation' => $r])->assertDontSee('Payer le jour J')
            ->call('choisirJourJ')->assertHasErrors('jour_j');
        $this->assertNull($r->fresh()->jour_j_at);

        Setting::set('jour_j_places_max', '10');
        Setting::set('jour_j_actif', '0');
        Livewire::actingAs($this->client)->test(Suivi::class, ['reservation' => $r])->assertDontSee('Payer le jour J');
    }

    public function test_seuil_de_maintien(): void
    {
        $this->reserver(1, 4);
        $r = $this->jourJ(2);
        $this->assertSame('maintenu', app(EvaluerSeuil::class)->handle($this->depart));

        $this->depart->update(['seuil_evalue_at' => null]);
        Setting::set('jour_j_compte_seuil', '0');
        $this->assertSame('a_decider', app(EvaluerSeuil::class)->handle($this->depart));
        $this->assertTrue(app(EvaluerSeuil::class)->annuler($this->depart, User::factory()->create(['role' => 'admin', 'actif' => true])));
        $this->assertFalse((bool) $r->fresh()->remboursement_a_faire);
        Mail::assertSent(DepartAnnule::class, fn ($m) => str_contains($m->render(), 'rien à payer'));
    }

    public function test_impression_un_billet_par_page_sans_banniere(): void
    {
        $r = $this->jourJ(5);
        $html = $this->actingAs($this->client)->get(route('reservations.imprimer', $r))->assertOk()->assertSee('Billet 5 sur 5')->getContent();
        $this->assertSame(5, substr_count($html, 'class="billet-card"'));
        $css = file_get_contents(public_path('css/cotatrans.css'));
        $this->assertStringContainsString('.billet-card + .billet-card { break-before: page;', $css);
        $this->assertMatchesRegularExpression('/@media print \{\s+[^{]*\.cookie/', $css);
    }

    public function test_decors_automatiques_et_reglables(): void
    {
        $this->travelTo('2026-12-10 10:00');
        $this->get('/')->assertOk()->assertDontSee('fete-bande', false);
        $this->travelTo('2026-12-21 10:00');
        $this->get('/')->assertSee('fete-attelage', false)->assertDontSee('fete-ouverture', false);
        $this->get(route('contact'))->assertOk()->assertDontSee('fete-bande', false);
        $this->travelTo('2027-01-01 00:01');
        $this->get('/')->assertSee('id="fete-ouverture"', false)->assertSee('année 2027')->assertDontSee('fete-scene', false);
        Setting::set('decor_nouvel_an', 'non');
        $this->get('/')->assertDontSee('fete-', false);
        Setting::set('decor_noel', 'oui');
        $this->get('/')->assertSee('fete-attelage', false);
    }

    public function test_banniere_de_fete_dans_les_emails_positifs_seulement(): void
    {
        $r = $this->jourJ();
        $rendu = fn ($m) => $m->render();

        $this->travelTo('2026-12-10 10:00');
        $this->assertStringNotContainsString('images/fetes', $rendu(new BilletsConfirmes($r)));
        $this->travelTo('2026-12-21 10:00');
        foreach ([new BilletsConfirmes($r), new \App\Mail\ReservationCreee($r), new \App\Mail\RappelDepart($r, 'veille')] as $m) {
            $this->assertStringContainsString('images/fetes/mail-noel.gif', $rendu($m));
        }
        foreach ([new DepartAnnule($r), new \App\Mail\PaiementRefuse($r, 'Illisible')] as $m) {
            $this->assertStringNotContainsString('images/fetes', $rendu($m));
        }
        $this->travelTo('2027-01-02 10:00');
        $this->assertStringContainsString('mail-nouvel-an-2027.gif', $rendu(new BilletsConfirmes($r)));
        $this->travelTo('2028-01-02 10:00');
        $this->assertStringContainsString('mail-nouvel-an.gif', $rendu(new BilletsConfirmes($r)));
        $this->assertFileExists(public_path('images/fetes/mail-nouvel-an.gif'));
        Setting::set('decor_mails', '0');
        $this->assertStringNotContainsString('images/fetes', $rendu(new BilletsConfirmes($r)));
    }

    public function test_les_reglages_s_enregistrent(): void
    {
        Setting::set('wave_link', 'https://pay.wave.com/m/M_ci_x/c/ci/');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        Livewire::test(Settings::class)->assertSet('data.decor_noel', 'auto')
            ->set('data.decor_noel', 'non')->set('data.jour_j_actif', false)->set('data.jour_j_places_max', 4)->set('data.decor_mails', false)
            ->call('save')->assertHasNoErrors();
        $this->assertSame('0', Setting::get('decor_mails'));
        $this->assertSame(['non', '0', '4'], [Setting::get('decor_noel'), Setting::get('jour_j_actif'), Setting::get('jour_j_places_max')]);
    }

    public function test_fetes_de_l_annee_aux_bonnes_dates(): void
    {
        foreach (['2027-02-07' => null, '2027-02-08' => 'ramadan', '2027-02-14' => 'ramadan', '2027-03-08' => 'femmes', '2027-03-09' => 'korite', '2027-03-12' => null,
            '2027-03-28' => 'paques', '2027-03-30' => null, '2027-05-01' => 'travail', '2027-05-16' => 'tabaski', '2027-05-30' => 'meres', '2027-06-20' => 'peres',
            '2027-08-07' => 'independance', '2027-08-14' => 'maouloud', '2027-08-15' => 'assomption', '2027-11-15' => 'paix', '2027-12-25' => 'noel',
            '2028-01-03' => 'nouvel-an', '2028-04-16' => 'paques', '2029-02-13' => 'ramadan', '2031-02-14' => 'valentin', '2031-01-02' => 'nouvel-an', '2031-01-10' => 'ramadan'] as $jour => $attendu) {
            $this->travelTo($jour.' 10:00');
            $this->assertSame($attendu, Fetes::enCours(), $jour);
        }
    }

    public function test_chaque_bande_s_affiche_sur_l_accueil_seulement(): void
    {
        $this->travelTo('2027-10-05 10:00');
        $r = $this->jourJ();
        $this->get('/')->assertOk()->assertDontSee('class="fm noprint"', false);
        foreach (Fetes::BANDES as $cle => $b) {
            Setting::set(Fetes::reglage($cle), 'oui');
            $html = $this->get('/')->assertOk()->assertSee($b['titre'])->assertSee('class="fm noprint"', false)->assertDontSee('fete-chute', false)->getContent();
            foreach ([...$b['gauche'], ...$b['droite']] as $m) {
                $this->assertStringContainsString('id="m-'.$m.'"', $html);
            }
            $this->assertStringNotContainsString('images/fetes', (new BilletsConfirmes($r))->render());   // pas d'image cassée dans les e-mails
            Setting::set(Fetes::reglage($cle), 'auto');
        }
        Setting::set('decor_ramadan', 'oui');
        $this->travelTo('2027-12-25 10:00');
        $this->assertSame('ramadan', Fetes::enCours());   // un essai de l'administrateur passe avant le décor du jour
        $this->get(route('contact'))->assertOk()->assertDontSee('class="fm noprint"', false);
    }

    public function test_l_admin_corrige_la_date_annoncee(): void
    {
        $this->travelTo('2027-03-01 10:00');
        Setting::set('wave_link', 'https://pay.wave.com/m/M_ci_x/c/ci/');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        Livewire::test(Settings::class)->assertSee('Date officielle : Korité')->assertSee('du 9 mars au 11 mars 2027')
            ->set('data.date_korite', '2027-03-10')->set('data.decor_paques', 'non')->call('save')->assertHasNoErrors();

        $this->assertSame('2027-03-10', Setting::get('date_korite'));
        Setting::set('decor_femmes', 'non');
        $this->travelTo('2027-03-09 10:00');
        $this->assertSame('ramadan', Fetes::enCours());
        $this->travelTo('2027-03-10 10:00');
        $this->assertSame('korite', Fetes::enCours());
        $this->travelTo('2027-03-28 10:00');
        $this->assertNull(Fetes::enCours());
        $this->travelTo('2028-02-26 10:00');   // l'année suivante, la date calculée reprend
        $this->assertSame('korite', Fetes::enCours());
    }

    public function test_annuler_a_la_main_une_reservation_payee_la_met_a_rembourser(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $payee = $this->reserver(2);
        $payee->update(['statut' => 'payee']);
        app(CancelReservation::class)->handle($payee, $admin);
        $this->assertTrue($payee->fresh()->remboursement_a_faire);

        $impayee = $this->reserver(1);
        app(CancelReservation::class)->handle($impayee, $admin);
        $this->assertFalse((bool) $impayee->fresh()->remboursement_a_faire);
    }
}
