<?php

namespace Tests\Feature;

use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Services\SasPay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Audit du paiement SasPay : essai refusé puis réussi, expiration, paiement tardif, devise. Aucun appel réel. */
class Lot23AuditSasPayTest extends TestCase
{
    use RefreshDatabase;

    private function reservation(string $statut = 'a_payer', array $en_plus = []): Reservation
    {
        config(['cotatrans.saspay.cle' => 'sk_live_fake', 'cotatrans.saspay.secret_webhook' => 'whsec_fake']);
        $v = Vehicule::create(['nom' => 'Bus', 'capacite' => 10, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Fête', 'slug' => 'f'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3), 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addDays(2), 'places_total' => 10, 'places_reservees' => 2, 'max_par_commande' => 8, 'statut' => 'ouvert']);

        return Reservation::create($en_plus + ['ref' => 'CT'.uniqid(), 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'quantite' => 2, 'prix_unitaire' => 1750, 'montant' => 3500, 'statut' => $statut, 'expire_at' => now()->addMinutes(20)]);
    }

    /** Session cs_1 : d'abord un essai refusé (solde insuffisant), puis payé au second essai. */
    private function fakeRefusPuisPaye(array $transaction = ['status' => 'SUCCESS', 'requested_amount' => '3500.00', 'currency' => 'XOF']): void
    {
        Http::fake([
            '*/checkout-sessions/' => Http::response(['id' => 'cs_new', 'checkout_url' => 'https://checkout.saspay.test/new'], 201),
            '*/checkout-sessions/cs_1/status/' => Http::sequence()
                ->push(['status' => 'PENDING', 'transaction_id' => 'tx1', 'transaction_status' => 'FAILED'])
                ->push(['status' => 'PAID', 'transaction_id' => 'tx2', 'transaction_status' => 'SUCCESS']),
            '*/payments/tx2/verify/' => Http::response($transaction),
        ]);
    }

    public function test_essai_refuse_ne_fait_pas_oublier_la_page_et_le_second_essai_livre_les_billets(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1']);
        $this->fakeRefusPuisPaye();
        $sp = app(SasPay::class);

        $this->assertSame('PENDING', $sp->verifier($r));          // essai refusé : solde insuffisant
        $this->assertSame('cs_1', $r->fresh()->saspay_session_id); // la page reste suivie

        $this->assertSame('PAID', $sp->verifier($r->fresh()));     // le client recharge et réessaie sur la même page
        $this->assertSame('payee', $r->fresh()->statut->value);
        $this->assertSame(2, $r->fresh()->billets()->count());
    }

    public function test_reprendre_le_paiement_reutilise_la_meme_page_apres_un_refus(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1']);
        Http::fake(['*/checkout-sessions/cs_1/status/' => Http::response(['status' => 'PENDING', 'transaction_status' => 'FAILED'])]);

        $this->assertSame('https://checkout.saspay.test/cs_1', app(SasPay::class)->creerSession($r));
        Http::assertNotSent(fn ($req) => $req->method() === 'POST');
    }

    public function test_page_expiree_oubliee_puis_nouvelle_page_alignee_sur_la_reservation(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_old', 'checkout_url' => 'https://checkout.saspay.test/old', 'expire_at' => now()->addMinutes(3)]);
        Http::fake([
            '*/checkout-sessions/cs_old/status/' => Http::response(['status' => 'EXPIRED']),
            '*/checkout-sessions/' => Http::response(['id' => 'cs_new', 'checkout_url' => 'https://checkout.saspay.test/new'], 201),
        ]);

        $this->assertSame('https://checkout.saspay.test/new', app(SasPay::class)->creerSession($r));
        $r->refresh();
        $this->assertSame('cs_new', $r->saspay_session_id);
        // Au moins 15 minutes pour payer, et la page SasPay se ferme exactement avec la réservation.
        $this->assertTrue($r->expire_at->gte(now()->addMinutes(14)));
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && $req['expires_at'] === $r->expire_at->copy()->utc()->toIso8601String());
    }

    public function test_paiement_apres_expiration_signale_une_seule_fois_en_remboursement(): void
    {
        $r = $this->reservation('expiree', ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1', 'expire_at' => null]);
        Http::fake([
            '*/checkout-sessions/cs_1/status/' => Http::response(['status' => 'PAID', 'transaction_id' => 'tx2']),
            '*/payments/tx2/verify/' => Http::response(['status' => 'SUCCESS', 'requested_amount' => '3500.00', 'currency' => 'XOF']),
        ]);
        $sp = app(SasPay::class);

        $sp->verifierEnAttente();   // le filet de sécurité surveille aussi les réservations expirées
        $r->refresh();
        $this->assertSame('expiree', $r->statut->value);           // aucun billet sans contrôle
        $this->assertTrue($r->remboursement_a_faire);             // visible dans Réservations > Remboursement à faire
        $this->assertNull($r->saspay_session_id);
        $this->assertSame(0, $r->billets()->count());
        $this->assertSame(1, \App\Models\JournalAudit::where('action', 'paiement.en_ligne_a_verifier')->count());

        $sp->verifierEnAttente();   // pas de nouvelle alerte toutes les 5 minutes
        $this->assertSame(1, \App\Models\JournalAudit::where('action', 'paiement.en_ligne_a_verifier')->count());
    }

    public function test_autre_devise_jamais_livree(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1']);
        Http::fake([
            '*/checkout-sessions/cs_1/status/' => Http::response(['status' => 'PAID', 'transaction_id' => 'tx2']),
            '*/payments/tx2/verify/' => Http::response(['status' => 'SUCCESS', 'requested_amount' => '3500.00', 'currency' => 'XAF']),
        ]);

        $this->assertSame('A_VERIFIER', app(SasPay::class)->verifier($r));
        $this->assertSame('a_payer', $r->fresh()->statut->value);
        $this->assertTrue($r->fresh()->remboursement_a_faire);
    }

    public function test_paiement_a_la_derniere_seconde_pas_expire(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1', 'expire_at' => now()->subMinute()]);
        Http::fake([
            '*/checkout-sessions/cs_1/status/' => Http::response(['status' => 'PAID', 'transaction_id' => 'tx2']),
            '*/payments/tx2/verify/' => Http::response(['status' => 'SUCCESS', 'requested_amount' => '3500.00', 'currency' => 'XOF']),
        ]);

        $this->artisan('reservations:expirer')->assertSuccessful();
        $this->assertSame('payee', $r->fresh()->statut->value);
    }

    public function test_page_de_la_reservation_verifie_seule_et_affiche_les_billets(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1']);
        Http::fake([
            '*/checkout-sessions/cs_1/status/' => Http::response(['status' => 'PAID', 'transaction_id' => 'tx2']),
            '*/payments/tx2/verify/' => Http::response(['status' => 'SUCCESS', 'requested_amount' => '3500.00', 'currency' => 'XOF']),
        ]);
        $this->actingAs($r->user);

        $this->get(route('reservations.show', $r))->assertSee('Reprendre le paiement')->assertSee('verifierPaiementEnLigne');

        Livewire::test(\App\Livewire\Reservations\Suivi::class, ['reservation' => $r])->call('verifierPaiementEnLigne');
        $this->assertSame('payee', $r->fresh()->statut->value);

        // Au plus une vérification toutes les 10 secondes par réservation.
        Http::fake();
        Cache::put('saspay-verif:'.$r->id, 1, 10);
        Livewire::test(\App\Livewire\Reservations\Suivi::class, ['reservation' => $r->fresh()])->call('verifierPaiementEnLigne');
        Http::assertNothingSent();
    }

    public function test_un_autre_client_ne_peut_pas_declencher_la_verification(): void
    {
        $r = $this->reservation(en_plus: ['saspay_session_id' => 'cs_1', 'checkout_url' => 'https://checkout.saspay.test/cs_1']);
        Http::fake();
        $this->actingAs(User::factory()->create());

        $this->get(route('paiement.retour', $r))->assertNotFound();
        Http::assertNothingSent();
    }
}
