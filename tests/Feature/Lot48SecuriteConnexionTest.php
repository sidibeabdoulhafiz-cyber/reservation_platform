<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Connexion;
use App\Mail\AlerteSecurite;
use App\Models\JournalAudit;
use App\Models\User;
use App\Support\CodeConnexion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Entrer dans le back-office : le changement d'adresse IP et la page client ne contournent plus rien. */
class Lot48SecuriteConnexionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $ip = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['email' => 'chef@exemple.ci', 'password' => 'bon-mot-de-passe-1', 'role' => 'admin', 'actif' => true, 'email_verified_at' => now()]);
    }

    /** Chaque essai vient d'une adresse IP différente. */
    private function essai(string $mdp, string $email = 'chef@exemple.ci'): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($this->ip, 250).'.'.($this->ip++ % 250 + 1)])->post('/login', ['email' => $email, 'password' => $mdp]);
    }

    public function test_changer_d_adresse_ip_ne_remet_pas_le_compteur_a_zero(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->essai('faux'.$i);
        }
        // Bloqué, même avec le bon mot de passe et une adresse IP jamais vue.
        $this->essai('bon-mot-de-passe-1')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Trop d’essais sur ce compte', session('errors')->first('email'));

        // Le propriétaire est prévenu une seule fois, et c'est noté.
        Mail::assertSent(AlerteSecurite::class, 1);
        Mail::assertSent(AlerteSecurite::class, fn ($m) => $m->hasTo('chef@exemple.ci') && str_contains($m->render(), 'personne n’est entré'));
        $this->assertSame(1, JournalAudit::where('action', 'securite.connexion_bloquee')->count());

        // La porte de l'administration partage le même compteur.
        \Filament\Facades\Filament::setCurrentPanel('admin');
        Livewire::test(Connexion::class)->fillForm(['email' => 'chef@exemple.ci', 'password' => 'bon-mot-de-passe-1'])->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest();

        // Après 15 minutes on peut réessayer ; les blocages suivants sont plus longs.
        $this->travel(16)->minutes();
        for ($i = 0; $i < 6; $i++) {
            $this->essai('encore'.$i);
        }
        $this->travel(30)->minutes();
        $this->essai('bon-mot-de-passe-1');
        $this->assertGuest();
        $this->travel(31)->minutes();
        $this->essai('bon-mot-de-passe-1');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_un_compte_inexistant_repond_pareil(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $rep = $this->essai('x', 'inconnu@exemple.ci');
        }
        $rep->assertSessionHasErrors('email');
        $this->assertStringContainsString('Trop d’essais sur ce compte', session('errors')->first('email'));
        Mail::assertNothingSent();
    }

    public function test_un_inconnu_ne_peut_pas_bloquer_l_appareil_du_proprietaire(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->essai('faux'.$i);
        }
        $expire = now()->addDays(5)->timestamp;
        $cookie = $this->admin->id.'|'.$expire.'|'.hash_hmac('sha256', $this->admin->id.'|'.$expire.'|'.$this->admin->getAuthPassword(), (string) config('app.key'));
        $this->withCookie(CodeConnexion::COOKIE, $this->admin->id.'|'.$expire.'|faux');
        $this->essai('bon-mot-de-passe-1');
        $this->assertGuest();   // cookie falsifié : refusé
        $this->withCookie(CodeConnexion::COOKIE, $cookie);
        $this->essai('bon-mot-de-passe-1');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_la_page_client_ne_contourne_plus_le_code_de_l_application(): void
    {
        $this->admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->essai('bon-mot-de-passe-1');
        $this->assertAuthenticated();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();

        // Pages d'administration situées hors de /admin : même règle.
        $this->essai('bon-mot-de-passe-1');
        $this->get('/remboursements/liste')->assertRedirect('/admin/login');
        $this->assertGuest();

        // La page de l'administration demande le code avant d'ouvrir la session.
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $page = Livewire::test(Connexion::class)->fillForm(['email' => 'chef@exemple.ci', 'password' => 'bon-mot-de-passe-1'])->call('authenticate');
        $this->assertGuest();
        $code = app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');
        $page->fillForm(['app' => ['code' => $code]], 'multiFactorChallengeForm')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame($this->admin->id, session('admin_double'));
        $this->get('/admin')->assertOk()->assertDontSee('Protégez votre compte');
    }

    public function test_activer_l_application_garde_la_session_et_la_retirer_previent(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Protégez votre compte');
        $this->admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->assertSame($this->admin->id, session('admin_double'));
        $this->admin->forceFill(['app_authentication_secret' => null])->save();
        $this->get('/contact');
        Mail::assertSent(AlerteSecurite::class, fn ($m) => str_contains($m->titre, 'double authentification a été retirée'));
    }

    public function test_code_e_mail_limite_par_compte(): void
    {
        config(['cotatrans.code_connexion' => true]);
        $this->actingAs($this->admin);
        for ($i = 0; $i < 15; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.($i + 1)])->post('/verification', ['code' => '000000']);
            $this->travel(61)->seconds();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])->post('/verification', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('dans une heure', session('errors')->first('code'));
    }

    public function test_page_avec_session_jamais_gardee_par_le_cache_de_l_hebergeur(): void
    {
        foreach (['/', '/login', '/register', '/contact'] as $page) {
            $r = $this->get($page)->assertOk()->assertHeader('X-Accel-Expires', '0')->assertHeader('Surrogate-Control', 'no-store');
            $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'), $page);
            $this->assertStringContainsString('private', $r->headers->get('Cache-Control'), $page);
        }
    }
}
