<?php

namespace Tests\Feature;

use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Paiement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Services\SasPay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Aucun appel réel à SasPay : toutes les réponses sont simulées avec Http::fake. */
class Lot14SasPayTest extends TestCase
{
    use RefreshDatabase;

    private function reservation(string $statut = 'a_payer'): Reservation
    {
        config(['cotatrans.saspay.cle' => 'sk_test_fake', 'cotatrans.saspay.secret_webhook' => 'whsec_fake']);
        $v = Vehicule::create(['nom' => 'Bus', 'capacite' => 10, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Fête', 'slug' => 'f'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3), 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addDays(2), 'places_total' => 10, 'places_reservees' => 2, 'max_par_commande' => 8, 'statut' => 'ouvert']);

        return Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => 2, 'prix_unitaire' => 3000, 'montant' => 6000, 'statut' => $statut, 'expire_at' => now()->addMinutes(20)]);
    }

    private function fakePaye(array $transaction = ['status' => 'SUCCESS', 'requested_amount' => 6000]): void
    {
        Http::fake([
            '*/checkout-sessions/' => Http::response(['data' => ['id' => 'cs_1', 'checkout_url' => 'https://pay.saspay.test/cs_1']], 201),
            '*/checkout-sessions/cs_1/status/' => Http::response(['data' => ['status' => 'PAID', 'transaction_id' => 'tx9']]),
            '*/payments/tx9/verify/' => Http::response(['data' => $transaction]),
        ]);
    }

    public function test_actif_seulement_si_configure_et_non_bascule_sur_wave(): void
    {
        config(['cotatrans.saspay.cle' => null]);
        $this->assertFalse(SasPay::actif());
        config(['cotatrans.saspay.cle' => 'sk_test_x']);
        $this->assertTrue(SasPay::actif());
        Setting::set('mode_paiement', 'wave');
        $this->assertFalse(SasPay::actif());
    }

    public function test_session_creee_avec_montant_exact_serveur(): void
    {
        $r = $this->reservation();
        $this->fakePaye();
        $url = app(SasPay::class)->creerSession($r);

        $this->assertSame('https://pay.saspay.test/cs_1', $url);
        Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['amount'] === 6000 && $req['currency'] === 'XOF' && $req['fee_charge_mode'] === 'DEDUCTED' && $req->hasHeader('Authorization'));
        $this->assertSame('cs_1', $r->fresh()->saspay_session_id);
    }

    public function test_paiement_confirme_delivre_les_billets_une_seule_fois(): void
    {
        Mail::fake();
        $r = $this->reservation();
        $this->fakePaye();
        $s = app(SasPay::class);
        $s->creerSession($r);

        $this->assertSame('PAID', $s->verifier($r->fresh()));
        $this->assertSame('PAID', $s->verifier($r->fresh()));   // retour client + notification : pas de doublon

        $this->assertSame('payee', $r->fresh()->statut->value);
        $this->assertSame(2, $r->fresh()->billets()->count());
        $this->assertSame(1, Paiement::where('reservation_id', $r->id)->count());
        $this->assertSame('saspay', Paiement::first()->fournisseur);
    }

    public function test_transaction_non_confirmee_ne_livre_rien(): void
    {
        $r = $this->reservation();
        $this->fakePaye(['status' => 'PENDING']);
        $s = app(SasPay::class);
        $s->creerSession($r);

        $this->assertSame('PENDING', $s->verifier($r->fresh()));
        $this->assertSame('a_payer', $r->fresh()->statut->value);
        $this->assertSame(0, $r->fresh()->billets()->count());
    }

    public function test_montant_different_ne_livre_rien_automatiquement(): void
    {
        $r = $this->reservation();
        $this->fakePaye(['status' => 'SUCCESS', 'requested_amount' => 100]);
        $s = app(SasPay::class);
        $s->creerSession($r);
        $s->verifier($r->fresh());

        $this->assertSame('a_payer', $r->fresh()->statut->value);
        $this->assertSame(0, Paiement::count());
    }

    public function test_paiement_tardif_sur_reservation_expiree_n_emet_pas_de_billet(): void
    {
        $r = $this->reservation('expiree');
        $this->fakePaye();
        $r->update(['saspay_session_id' => 'cs_1']);
        app(SasPay::class)->verifier($r->fresh());

        $this->assertSame(0, $r->fresh()->billets()->count());
        $this->assertSame('expiree', $r->fresh()->statut->value);
    }

    public function test_webhook_signature_obligatoire_pour_agir(): void
    {
        $r = $this->reservation();
        $r->forceFill(['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://pay.saspay.test/cs_1'])->save();
        $this->fakePaye();
        $corps = json_encode(['event' => 'transaction.success', 'data' => ['status' => 'SUCCESS']]);
        $ts = (string) time();
        $envoyer = fn (array $entetes) => $this->call('POST', '/webhooks/saspay', [], [], [], ['CONTENT_TYPE' => 'application/json'] + $entetes, $corps);

        // Sans signature, mauvaise signature, horodatage trop vieux : réponse 200 (l'adresse reste enregistrable) mais AUCUNE action.
        $envoyer([])->assertOk()->assertJson(['traite' => false]);
        $envoyer(['HTTP_X_WEBHOOK_SIGNATURE' => 'faux', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts])->assertOk()->assertJson(['traite' => false]);
        $vieux = (string) (time() - 3600);
        $envoyer(['HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $vieux.'.'.$corps, 'whsec_fake'), 'HTTP_X_WEBHOOK_TIMESTAMP' => $vieux])->assertJson(['traite' => false]);
        Http::assertNothingSent();
        $this->assertSame('a_payer', $r->fresh()->statut->value);

        // Signature valide : le statut est redemandé à SasPay, puis la réservation est payée.
        $envoyer(['HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$corps, 'whsec_fake'), 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts])->assertOk()->assertJson(['traite' => true]);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/checkout-sessions/cs_1/status/'));
        $this->assertSame('payee', $r->fresh()->statut->value);
    }

    public function test_adresse_du_webhook_ouverte_dans_un_navigateur(): void
    {
        config(['cotatrans.saspay.cle' => null, 'cotatrans.saspay.secret_webhook' => 'whsec_fake']);
        $this->get('/webhooks/saspay')->assertOk()
            ->assertJson(['ok' => true, 'cle_saspay' => 'absente', 'secret_notifications' => 'présent'])
            ->assertDontSee('whsec_fake');
    }

    public function test_page_de_paiement_bascule_entre_saspay_et_wave(): void
    {
        $r = $this->reservation();
        $this->actingAs($r->user)->get(route('reservations.show', $r))->assertOk()->assertSee('Payer maintenant')->assertDontSee('Envoyez la capture du reçu');

        Setting::set('mode_paiement', 'wave');
        $this->actingAs($r->user)->get(route('reservations.show', $r))->assertOk()->assertDontSee('Payer maintenant')->assertSee('Envoyez la capture du reçu');
    }
}
