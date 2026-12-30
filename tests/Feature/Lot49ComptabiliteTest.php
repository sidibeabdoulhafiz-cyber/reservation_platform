<?php

namespace Tests\Feature;

use App\Actions\Comptabilite\ClasserSortie;
use App\Actions\Comptabilite\SuivreArgent;
use App\Filament\Pages\Comptabilite;
use App\Filament\Widgets\ArgentSasPay;
use App\Mail\AlerteSecurite;
use App\Models\Reservation;
use App\Models\SortieArgent;
use App\Models\User;
use App\Services\SasPay;
use App\Support\Comptabilite as Calcul;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Lot49ComptabiliteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $dispo = 100000;

    private bool $panne = false;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2026-12-25 10:00');
        config(['cotatrans.saspay.cle' => 'sk_live_fake', 'cotatrans.saspay.secret_webhook' => 'whsec_fake']);
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        Filament::setCurrentPanel('admin');
        Http::fake(fn ($r) => $this->panne ? Http::response('panne', 500) : Http::response(['count' => 2, 'results' => [
            ['country' => 'CI', 'currency' => 'XOF', 'available_amount' => $this->dispo.'.00', 'pending_amount' => '7000.00', 'is_frozen' => false],
            ['country' => 'CM', 'currency' => 'XAF', 'available_amount' => '999999.00', 'pending_amount' => '0.00', 'is_frozen' => false],
        ]]));
    }

    private function resa(int $montant, bool $aRembourser = true): Reservation
    {
        $r = Reservation::create(['ref' => 'RES-'.uniqid(), 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'quantite' => 1, 'prix_unitaire' => $montant, 'montant' => $montant, 'statut' => $aRembourser ? 'annulee' : 'payee']);
        $r->forceFill(['remboursement_a_faire' => $aRembourser])->save();
        $r->paiements()->create(['transaction_id' => 'SP_'.uniqid(), 'montant_declare' => $montant, 'montant_attendu' => $montant, 'quantite_deduite' => 1, 'controle' => 'conforme', 'capture_path' => 'saspay', 'capture_hash' => uniqid(), 'statut' => 'valide', 'fournisseur' => 'saspay', 'verifie_at' => now()]);

        return $r;
    }

    public function test_solde_lu_sans_jamais_deplacer_d_argent(): void
    {
        $this->resa(3500);
        $this->assertTrue(app(SuivreArgent::class)->relever());
        $this->assertSame([100000, 7000], [SuivreArgent::etat()['disponible'], SuivreArgent::etat()['attente']]);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), 'api.saspay.me/api/v1/merchant-balances/'));
        Livewire::actingAs($this->admin)->test(ArgentSasPay::class)->assertSee(['100 000 F', '7 000 F', '3 500 F', 'Vous avez assez'])->assertDontSee(['À classer (', 'sk_live']);

        // Panne : l'ancien solde reste affiché, avec un avertissement, et aucune fausse sortie n'est créée.
        $this->panne = true;
        $this->assertFalse(app(SuivreArgent::class)->relever());
        Livewire::test(ArgentSasPay::class)->assertSee(['SasPay ne répond pas', '100 000 F']);
        $this->assertSame(0, SortieArgent::count());

        // Aucune route SasPay qui fait sortir de l'argent n'existe dans le code.
        foreach (\Illuminate\Support\Facades\File::allFiles(app_path()) as $f) {
            $this->assertDoesNotMatchRegularExpression('#[\'"]/?(payouts|settlements|wallet-transfers|merchant-ip)#', $f->getContents(), $f->getFilename());
        }
    }

    public function test_une_baisse_du_solde_est_signalee_puis_classee_en_remboursement(): void
    {
        [$a, $b] = [$this->resa(3500), $this->resa(7000)];
        $suivi = app(SuivreArgent::class);
        $suivi->relever();
        $this->dispo = 99500;   // frais : ignoré
        $suivi->relever();
        $this->assertSame(0, SortieArgent::count());
        $this->dispo = 89000;
        $suivi->relever();
        $suivi->relever();
        $s = SortieArgent::sole();
        $this->assertSame([10500, 'solde', null], [$s->montant, $s->source, $s->categorie]);

        // Le message SasPay du même retrait complète la ligne, il ne la double pas (même reçu deux fois).
        $evt = ['event' => 'settlement.success', 'data' => ['reference' => 'SET-1', 'amount' => '10500.00']];
        $suivi->notification($evt);
        $suivi->notification($evt);
        $this->assertSame(['SET-1', 'saspay'], [SortieArgent::sole()->reference, SortieArgent::sole()->source]);

        $page = Livewire::actingAs($this->admin)->test(ArgentSasPay::class)->assertSet('aPresenter', $s->id)->assertSee('À classer (1)');
        Livewire::test(ArgentSasPay::class)->assertSet('aPresenter', null);   // la fenêtre ne revient pas sans cesse
        $page->mountAction('classer', ['s' => $s->id])->assertMountedActionModalSee('Sortie d’argent : 10 500 F')
            ->setActionData(['categorie' => 'remboursement', 'clients' => [$a->id, $b->id]])->callMountedAction()->assertHasNoErrors()->assertDispatched('remboursements-changes');
        $this->assertSame('remboursement', $s->fresh()->categorie);
        $this->assertNotNull($a->fresh()->rembourse_at);
        $this->assertFalse((bool) $b->fresh()->remboursement_a_faire);

        $this->expectExceptionMessage('ne peut plus changer');
        app(ClasserSortie::class)->handle($s, ['categorie' => 'carburant'], $this->admin);
    }

    public function test_retrait_note_a_la_main_puis_vu_par_le_solde_n_est_pas_double(): void
    {
        app(SuivreArgent::class)->relever();
        app(ClasserSortie::class)->noter(['source' => 'manuel', 'montant' => 50000, 'categorie' => 'carburant'], $this->admin);
        app(ClasserSortie::class)->noter(['source' => 'caisse', 'montant' => 50000, 'categorie' => 'chauffeur'], $this->admin);
        $this->dispo = 48300;   // 50 000 F et les frais de retrait
        app(SuivreArgent::class)->relever();
        $this->assertSame(2, SortieArgent::count());
        // Un deuxième retrait pareil est bien signalé.
        $this->dispo = 0;
        app(SuivreArgent::class)->relever();
        $this->assertSame(1, SortieArgent::aClasser()->count());
    }

    public function test_notification_signee_obligatoire_et_administrateurs_prevenus(): void
    {
        $corps = json_encode(['event' => 'transaction.success', 'data' => ['id' => 'x1', 'type' => 'RETRAIT', 'amount' => '20000.00']]);
        $t = (string) time();
        $this->travelBack();
        $envoi = fn (string $sig) => $this->call('POST', '/webhooks/saspay', [], [], [], ['HTTP_X-Webhook-Signature' => $sig, 'HTTP_X-Webhook-Timestamp' => $t, 'CONTENT_TYPE' => 'application/json'], $corps);
        $envoi('faux')->assertJson(['traite' => false]);
        $this->assertSame(0, SortieArgent::count());
        $envoi(hash_hmac('sha256', $t.'.'.$corps, 'whsec_fake'))->assertJson(['traite' => true]);
        $this->assertSame(20000, SortieArgent::sole()->montant);
        $this->get('/contact');
        Mail::assertSent(AlerteSecurite::class, fn ($m) => $m->hasTo($this->admin->email) && str_contains($m->titre, '20 000 F'));
    }

    public function test_regles_de_classement(): void
    {
        $r = $this->resa(30000);
        $s = SortieArgent::create(['source' => 'saspay', 'reference' => 'A', 'montant' => 20000, 'fait_at' => now()]);
        $c = app(ClasserSortie::class);
        foreach ([[['categorie' => 'pirate'], 'Choisissez'], [['categorie' => 'autre'], 'note'], [['categorie' => 'remboursement'], 'Cochez'], [['categorie' => 'remboursement', 'clients' => [$r->id]], 'plus que les']] as [$data, $texte]) {
            try {
                $c->handle($s, $data, $this->admin);
                $this->fail($texte);
            } catch (ValidationException $e) {
                $this->assertStringContainsString($texte, $e->getMessage());
            }
        }
        $this->assertNull($r->fresh()->rembourse_at);
        $c->handle($s, ['categorie' => 'location', 'montant' => 5], $this->admin);
        $this->assertSame(20000, $s->fresh()->montant);   // montant SasPay non modifiable
        $c->handle($s, ['categorie' => 'benefice'], $this->admin);
        $this->assertSame(2, \App\Models\JournalAudit::where('action', 'argent.classe')->count());
        $s->delete();
        $this->assertNotNull($s->fresh());

        $this->expectException(HttpException::class);
        $c->handle($s, ['categorie' => 'location'], $r->user);
    }

    public function test_un_retrait_partage_entre_plusieurs_usages(): void
    {
        $r = $this->resa(20000);
        $s = SortieArgent::create(['source' => 'saspay', 'reference' => 'B', 'montant' => 300000, 'fait_at' => now()]);
        $bon = [['categorie' => 'carburant', 'montant' => 120000], ['categorie' => 'benefice', 'montant' => '100000'], ['categorie' => 'remboursement', 'montant' => 20000, 'clients' => [$r->id]], ['categorie' => 'especes', 'montant' => 60000]];
        $faux = fn (int $i, array $x) => array_replace($bon, [$i => $x + $bon[$i]]);
        foreach ([
            [[$bon[0]], 'au moins deux'], [$faux(0, ['montant' => 130000]), 'doivent être égaux'], [$faux(0, ['categorie' => 'ignore']), 'chaque ligne'],
            [$faux(0, ['categorie' => 'partage']), 'chaque ligne'], [$faux(0, ['categorie' => 'autre']), 'petite note'], [$faux(0, ['montant' => 0]), 'montant de chaque'],
            [$faux(2, ['clients' => []]), 'Cochez'], [array_replace($bon, [0 => ['montant' => 130000] + $bon[0], 2 => ['montant' => 10000] + $bon[2]]), 'de cette ligne'],
            [$faux(0, ['categorie' => 'remboursement', 'clients' => [$r->id]]), 'deux lignes'],
        ] as [$parts, $texte]) {
            try {
                app(ClasserSortie::class)->handle($s, ['categorie' => 'partage', 'parts' => $parts], $this->admin);
                $this->fail($texte);
            } catch (ValidationException $e) {
                $this->assertStringContainsString($texte, $e->getMessage());
            }
        }
        $this->assertSame([null, null], [$s->fresh()->categorie, $r->fresh()->rembourse_at]);

        // Par la fenêtre, comme l'administrateur.
        Livewire::actingAs($this->admin)->test(ArgentSasPay::class)->mountAction('classer', ['s' => $s->id])
            ->setActionData(['categorie' => 'partage', 'parts' => array_slice($bon, 0, 2)])->assertMountedActionModalSee('Reste à répartir : 80 000 F sur 300 000 F')
            ->callMountedAction()->assertNotified('Rien n’a été enregistré')->assertMountedActionModalSee('Reste à répartir')
            ->setActionData(['parts' => $bon])->assertMountedActionModalSee('Tout est réparti')->callMountedAction()->assertHasNoErrors();
        $s->refresh();
        $this->assertSame(['partage', 4, [$r->id]], [$s->categorie, count($s->parts), $s->reservation_ids]);
        $this->assertNotNull($r->fresh()->rembourse_at);

        // Chaque part est comptée à sa place ; l'argent gardé en espèces n'est pas une dépense.
        $c = Calcul::resume(now()->startOfMonth(), now()->endOfMonth());
        $this->assertSame([120000, ['carburant' => 120000], 100000, 60000, 20000], [$c['depenses'], $c['parDepense'], $c['benefice'], $c['especes'], $c['rembourse']]);
        $this->actingAs($this->admin)->get('/admin/comptabilite')->assertOk()->assertSee(['Carburant : 120 000 F', 'Plusieurs choses à la fois', 'Gardé en espèces']);
    }

    public function test_un_partage_se_corrige_et_se_note_a_la_main(): void
    {
        $deux = [['categorie' => 'carburant', 'montant' => 30000], ['categorie' => 'chauffeur', 'montant' => 20000]];
        $s = app(ClasserSortie::class)->noter(['source' => 'manuel', 'montant' => 50000, 'categorie' => 'partage', 'parts' => $deux], $this->admin);
        $page = Livewire::actingAs($this->admin)->test(Comptabilite::class)
            ->mountAction(\Filament\Actions\Testing\TestAction::make('classer')->table($s))->assertMountedActionModalSee('Tout est réparti');
        $page->setActionData(['categorie' => 'location'])->callMountedAction()->assertHasNoErrors();
        $this->assertSame(['location', null, 50000], [$s->fresh()->categorie, $s->fresh()->parts, $s->fresh()->montant]);
        $this->assertSame(['location' => 50000], Calcul::resume(now()->startOfMonth(), now()->endOfMonth())['parDepense']);
    }

    public function test_page_comptabilite_calcule_le_mois_et_reste_reservee_a_l_administrateur(): void
    {
        $this->resa(10000, false);
        $this->resa(5000)->update(['rembourse_at' => now(), 'remboursement_a_faire' => false]);
        app(ClasserSortie::class)->noter(['source' => 'caisse', 'montant' => 2000, 'categorie' => 'carburant'], $this->admin);
        app(ClasserSortie::class)->noter(['source' => 'manuel', 'montant' => 1000, 'categorie' => 'benefice'], $this->admin);
        // 15 000 encaissés, frais 510 + 200, 5 000 remboursés, 2 000 de carburant.
        $r = Calcul::resume(now()->startOfMonth(), now()->endOfMonth());
        $this->assertSame([15000, 710, 5000, 2000, 1000, 7290], [$r['encaisse'], $r['frais'], $r['rembourse'], $r['depenses'], $r['benefice'], $r['resultat']]);
        $this->actingAs($this->admin)->get('/admin/comptabilite')->assertOk()->assertSee(['7 290 F', 'Carburant', 'Décembre 2026']);
        Livewire::test(Comptabilite::class)->set('mois', '2026-11')->assertSee('Aucune sortie ce mois-ci')->set('mois', "x' OR 1")->assertSee('7 290 F');
        $this->get('/admin')->assertOk()->assertSee('Argent sur SasPay');
        $this->actingAs(User::factory()->create(['role' => 'controleur', 'actif' => true]))->get('/admin/comptabilite')->assertForbidden();
    }

    public function test_argent_des_contrats_par_service_et_export(): void
    {
        $this->resa(10000, false);
        $t = \App\Models\TransportRegulier::create(['ref' => 'TRP-1', 'jeton' => str_repeat('a', 40), 'type_client' => 'entreprise', 'etablissement' => 'Usine Test', 'commune_etablissement' => 'Yopougon', 'effectif' => 30, 'date_debut' => '2026-12-01',
            'contact_nom' => 'Awa', 'contact_tel' => '0700000000', 'contact_email' => 'a@example.test', 'prix_mensuel' => 800000, 'statut' => 'en_cours']);
        $page = Livewire::actingAs($this->admin)->test(Comptabilite::class)->assertSee(['Contrats du mois', 'Usine Test', 'Reste à recevoir : 800 000 F']);
        $page->mountAction('noterEntree', ['contrat' => $t->id])->assertActionDataSet(['montant' => 800000, 'payeur' => 'Usine Test'])
            ->setActionData(['montant' => 500000, 'moyen' => 'virement'])->callMountedAction()->assertHasNoErrors()->assertSee('Reste à recevoir : 300 000 F');
        $page->callAction('noterEntree', ['montant' => 50000, 'payeur' => 'Famille Koné', 'service' => 'groupe', 'moyen' => 'especes', 'recu_at' => '2026-12-20'])->assertHasNoErrors();

        [$de, $a] = [now()->startOfMonth(), now()->endOfMonth()];
        $r = Calcul::resume($de, $a);
        $this->assertSame([10000, 550000, 440, 559560], [$r['encaisse'], $r['entrees'], $r['frais'], $r['resultat']]);
        $this->assertSame(['Transport du personnel' => 500000, 'Voyage de groupe' => 50000, 'Cars pour les événements' => 10000], Calcul::parService($de, $a)->map(fn ($s) => $s['encaisse'])->all());
        $this->assertSame(560000, Calcul::parMoyen($de, $a)->sum());
        // Le tableur donne le même résultat que la page.
        $total = Calcul::journal($de, $a)->last();
        $this->assertSame(559560, $total[6] - $total[7]);
        $page->callAction('exporter')->assertFileDownloaded('comptabilite-2026-12.xlsx');

        // Une erreur s'annule, elle ne s'efface pas.
        $e = \App\Models\EntreeArgent::where('service', 'groupe')->sole();
        $page->callAction('annulerEntree', arguments: ['e' => $e->id])->assertDontSee('Famille Koné');
        $e->delete();
        $this->assertNotNull($e->fresh()->annulee_at);
        $this->assertSame(500000, Calcul::resume($de, $a)['entrees']);

        try {
            app(\App\Actions\Comptabilite\NoterEntree::class)->handle(['montant' => 100, 'payeur' => 'X', 'service' => 'pirate', 'moyen' => 'wave'], $this->admin);
            $this->fail('Service inconnu accepté.');
        } catch (ValidationException $x) {
            $this->assertStringContainsString('service', $x->getMessage());
        }
        $this->expectException(HttpException::class);
        app(\App\Actions\Comptabilite\NoterEntree::class)->handle(['montant' => 100], User::factory()->create(['role' => 'client']));
    }
}
