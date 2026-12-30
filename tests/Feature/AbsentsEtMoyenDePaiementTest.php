<?php

namespace Tests\Feature;

use App\Filament\Resources\Absences\Pages\ManageAbsences;
use App\Filament\Widgets\AFaire;
use App\Filament\Widgets\Remboursements;
use App\Livewire\Controle\Discussions;
use App\Models\Alerte;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Services\SasPay;
use App\Support\QuestionAbsence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AbsentsEtMoyenDePaiementTest extends TestCase
{
    use RefreshDatabase;

    private Depart $depart;

    private User $admin;

    private User $agent;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-10-01 20:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->agent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $this->zone = Zone::create(['nom' => 'Abobo', 'slug' => 'abobo', 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car', 'capacite' => 20, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
        $this->depart = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'commune_depart' => 'Abobo', 'depart_at' => '2027-10-02 10:00', 'retour_at' => '2027-10-03 01:00', 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 10, 'statut' => 'ouvert', 'controleur_id' => $this->agent->id]);
        $this->depart->tarifs()->create(['zone_id' => $this->zone->id, 'prix' => 3500, 'ordre' => 1, 'actif' => true, 'heure_ramassage' => '10:00', 'point_rdv' => 'Mairie']);
    }

    private function payee(string $nom = 'Awa Koné', ?string $reseau = null): Reservation
    {
        $r = Reservation::create(['ref' => 'CT'.strtoupper(uniqid()), 'user_id' => User::factory()->create(['name' => $nom, 'tel' => '0700000001'])->id, 'type' => 'transport', 'depart_id' => $this->depart->id, 'zone_id' => $this->zone->id,
            'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'payee']);
        $r->billets()->create(['numero' => 'T'.strtoupper(uniqid()), 'depart_id' => $this->depart->id, 'statut' => 'valide']);
        $r->paiements()->create(['transaction_id' => 'SP_'.str()->uuid(), 'montant_declare' => 3500, 'montant_attendu' => 3500, 'quantite_deduite' => 1, 'controle' => 'conforme', 'capture_path' => 'saspay', 'capture_hash' => uniqid(), 'statut' => 'valide', 'fournisseur' => 'saspay', 'reseau' => $reseau]);
        $this->depart->fresh()->increment('places_reservees');

        return $r->fresh();
    }

    private function page(Reservation $r): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($r->user)->get(route('reservations.index'))->assertOk();
    }

    public function test_question_un_jour_apres_seulement_si_jamais_scanne(): void
    {
        [$absent, $aller, $retour] = [$this->payee(), $this->payee('Yao'), $this->payee('Mariam')];
        $aller->billets()->update(['aller_scanne_at' => now()]);
        $retour->billets()->update(['retour_scanne_at' => now()]);
        $this->travelTo('2027-10-03 20:00');   // moins d'un jour après le retour
        $this->page($absent)->assertDontSee('question-remb', false);
        $this->travelTo('2027-10-04 01:01');
        $this->page($absent)->assertSee('Avez-vous voyagé avec nous ?')->assertSee('Non, et je ne suis pas remboursé')->assertSee('data-auto="1"', false);
        $this->page($aller)->assertDontSee('Avez-vous voyagé avec nous ?');
        $this->page($retour)->assertDontSee('Avez-vous voyagé avec nous ?');

        // Vue sans répondre : plus jamais d'elle-même, mais il peut répondre sur sa réservation.
        $this->actingAs($absent->user)->postJson(route('absence.vue', $absent))->assertOk();
        $this->page($absent)->assertDontSee('question-remb', false);
        $this->get(route('reservations.show', $absent))->assertSee('data-q-ouvrir', false)->assertSee('data-auto="0"', false);
        $this->actingAs($aller->user)->postJson(route('absence.repondre', $absent), ['reponse' => 'non'])->assertNotFound();
        $this->actingAs($absent->user)->postJson(route('absence.repondre', $absent), ['reponse' => 'x'])->assertUnprocessable();
        $this->travelTo('2027-11-15 10:00');
        $this->assertFalse(QuestionAbsence::concerne($absent->fresh()), 'Trop ancien.');
    }

    public function test_non_signale_l_administrateur_sans_rien_rembourser_tout_seul(): void
    {
        [$non, $oui, $voyage] = [$this->payee('Awa Koné', 'wave_ci'), $this->payee('Yao Oui'), $this->payee('Mariam Voyage')];
        $this->travelTo('2027-10-04 10:00');
        foreach ([[$non, 'non'], [$oui, 'oui'], [$voyage, 'voyage']] as [$r, $rep]) {
            $this->actingAs($r->user)->postJson(route('absence.repondre', $r), ['reponse' => $rep])->assertOk();
            $this->assertSame(['payee', false], [$r->fresh()->statut->value, (bool) $r->fresh()->remboursement_a_faire]);
        }
        $this->actingAs($non->user)->postJson(route('absence.repondre', $non), ['reponse' => 'oui']);
        $this->assertSame('non', $non->fresh()->absence_client, 'Une seule réponse.');
        $this->assertSame(1, Alerte::where('user_id', $this->admin->id)->where('titre', 'like', '%dit ne pas être remboursé')->count());

        $this->actingAs($this->admin)->get('/admin/absents-payes')->assertOk()->assertSee(['Awa Koné', 'Yao Oui', 'Rembourser par Wave'])->assertDontSee('Mariam Voyage');
        Livewire::test(AFaire::class)->assertSee('Absents non remboursés');
        $this->assertSame(1, QuestionAbsence::aTraiter()->count());

        $page = Livewire::test(ManageAbsences::class);
        $page->callTableAction('aRembourser', $non)->assertHasNoTableActionErrors();
        $page->callTableAction('dejaRembourse', $oui)->assertHasNoTableActionErrors();
        $this->assertSame(['annulee', true], [$non->fresh()->statut->value, (bool) $non->fresh()->remboursement_a_faire]);
        $o = $oui->fresh();
        $this->assertSame(['annulee', false, 'oui'], [$o->statut->value, (bool) $o->remboursement_a_faire, $o->rembourse_client]);
        $this->assertSame(0, QuestionAbsence::aTraiter()->count());
        $page->assertCanNotSeeTableRecords([$non, $oui]);
        Livewire::test(Remboursements::class)->assertSee('Rembourser par Wave')->assertSee('Awa Koné')->assertDontSee('Yao Oui');
        $this->actingAs($this->agent)->get('/admin/absents-payes')->assertForbidden();
    }

    public function test_moyen_de_paiement_lu_chez_saspay_et_affiche(): void
    {
        config(['cotatrans.saspay.cle' => 'sk_test_fake', 'cotatrans.saspay.secret_webhook' => 'whsec_fake']);
        $orange = $this->payee('Awa Koné');
        $djamo = $this->payee('Yao');
        $uuid = '9b0c1d2e-3f4a-4b5c-8d6e-7f8a9b0c1d2e';
        Http::fake([
            '*/networks/*' => Http::response(['results' => [['id' => $uuid, 'code' => 'orange_ci', 'name' => 'Orange Money CI']]]),
            '*/verify/' => Http::response(['data' => ['status' => 'SUCCESS', 'network' => $uuid]]),
        ]);
        $this->assertSame(0, app(SasPay::class)->completerMoyens(), 'Seulement les clients à rembourser.');
        $orange->update(['statut' => 'annulee', 'remboursement_a_faire' => true]);
        $this->assertStringContainsString('regardez le moyen dans SasPay', $orange->fresh()->consigneRemboursement());
        $this->assertSame(1, app(SasPay::class)->completerMoyens());
        $this->assertSame('Rembourser par Orange Money', $orange->fresh()->consigneRemboursement());

        // Notification signée : réseau et numéro débité.
        $tx = substr($djamo->paiements->first()->transaction_id, 3);
        $corps = json_encode(['event' => 'transaction.success', 'data' => ['id' => $tx, 'type' => 'PAIEMENT', 'status' => 'SUCCESS', 'network' => 'djamo_ci', 'msisdn' => '2250700000009']]);
        $envoi = fn (string $sig) => $this->call('POST', '/webhooks/saspay', [], [], [], ['HTTP_X-Webhook-Signature' => $sig, 'HTTP_X-Webhook-Timestamp' => (string) time(), 'CONTENT_TYPE' => 'application/json'], $corps);
        $envoi('faux')->assertOk();
        $this->assertNull($djamo->paiements()->first()->reseau);
        $envoi(hash_hmac('sha256', time().'.'.$corps, 'whsec_fake'))->assertOk();
        $this->assertSame('Rembourser par Djamo au 07 00 00 00 09', str_replace("\u{00A0}", ' ', $djamo->fresh()->consigneRemboursement()));

        $p = $djamo->paiements()->first();
        foreach ([[null, 'Rembourser par Wave'], ['jour_j_especes', 'espèces'], ['jour_j_mobile', 'quel réseau']] as [$f, $texte]) {
            $p->forceFill(['fournisseur' => $f, 'numero_payeur' => null])->save();
            $this->assertStringContainsString($texte, $djamo->fresh()->consigneRemboursement());
        }
        $this->assertStringContainsString('inconnu', (new Reservation)->consigneRemboursement());
    }

    public function test_le_numero_du_client_est_visible_par_l_agent_seulement(): void
    {
        $r = $this->payee();
        $this->actingAs($this->agent)->get(route('controle.discussion', [$this->depart, $r->user_id]))->assertOk()->assertSee('0700000001');
        Livewire::test(Discussions::class)->assertSee('0700000001');
        $this->agent->update(['tel' => '0555555555']);
        $this->actingAs($r->user)->get(route('discussion', $this->depart))->assertOk()->assertDontSee('0555555555');
    }

    public function test_avis_en_fenetre_seulement_a_ceux_qui_ont_voyage(): void
    {
        [$scanne, $absent] = [$this->payee('Awa Koné'), $this->payee('Yao')];
        $this->travelTo('2027-10-02 12:00');
        $scanne->billets()->update(['aller_scanne_at' => now()]);
        $this->page($scanne)->assertDontSee('question-remb', false);
        $this->travelTo('2027-10-04 10:00');
        $this->page($scanne)->assertSee('Comment s’est passé votre voyage ?')->assertSee('Envoyer mon avis');
        $this->page($absent)->assertDontSee('Comment s’est passé votre voyage ?')->assertSee('Avez-vous voyagé avec nous ?');
        $this->actingAs($absent->user)->postJson(route('avis.fenetre', $absent), ['reponse' => 5])->assertUnprocessable();
        $this->postJson(route('avis.fenetre', $scanne), ['reponse' => 1])->assertNotFound();
        $this->actingAs($scanne->user)->postJson(route('avis.fenetre', $scanne), ['reponse' => 9])->assertUnprocessable();
        $this->postJson(route('avis.fenetre', $scanne), ['reponse' => 4, 'texte' => 'Bien <script>alert(1)</script>', 'accord' => true])->assertOk();
        $this->postJson(route('avis.fenetre', $scanne), ['reponse' => 1])->assertOk();
        $a = \App\Models\Avis::sole();
        $this->assertSame([4, 'Bien alert(1)', true, null], [$a->note, $a->texte, $a->accord_public, $a->publie_at], 'Gardé tel quel, jamais publié tout seul.');
        $this->page($scanne)->assertDontSee('question-remb', false);
        $this->actingAs($this->admin)->get('/admin/avis')->assertOk()->assertSee('Awa Koné');

        // Il dit avoir voyagé : son avis lui est demandé à la visite suivante.
        $this->actingAs($absent->user)->postJson(route('absence.repondre', $absent), ['reponse' => 'voyage'])->assertOk();
        $this->page($absent)->assertSee('Comment s’est passé votre voyage ?');
        \App\Models\Setting::set('avis_fenetre', '0');
        $this->page($absent)->assertDontSee('question-remb', false);
    }

    public function test_verifications_automatiques_une_seule_relance_le_jour_seulement(): void
    {
        $absent = $this->payee('Awa Koné');
        $meme = Reservation::create(['ref' => 'CTMEME', 'user_id' => $absent->user_id, 'type' => 'transport', 'depart_id' => $this->depart->id, 'zone_id' => $this->zone->id, 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'annulee']);
        $meme->forceFill(['rembourse_at' => '2027-10-02 08:00'])->save();
        $this->travelTo('2027-10-05 03:00');
        $this->assertSame(0, \App\Support\SuiviAutomatique::passer(), 'Jamais la nuit.');
        $this->travelTo('2027-10-05 10:00');
        $this->assertSame(2, \App\Support\SuiviAutomatique::passer(), 'Équipe prévenue du départ sans scan, et un seul message au client.');
        $this->assertSame(0, \App\Support\SuiviAutomatique::passer());
        $this->assertSame(1, Alerte::where('user_id', $this->admin->id)->where('titre', 'Aucun QR code scanné')->count());
        $this->assertSame(['Avez-vous reçu votre remboursement ?'], Alerte::where('user_id', $absent->user_id)->pluck('titre')->all());
        $this->travelTo('2027-10-08 11:00');
        $this->assertSame(1, \App\Support\SuiviAutomatique::passer());
        $url = Alerte::where('user_id', $absent->user_id)->latest('id')->first()->url;
        $this->actingAs($absent->user)->get($url)->assertOk()->assertSee('data-force="1"', false)->assertSee('Avez-vous voyagé avec nous ?');
        $this->travelTo('2027-10-20 11:00');
        $this->assertSame(0, \App\Support\SuiviAutomatique::passer(), 'Une seule relance par réservation.');
        $this->assertSame(['payee', false], [$absent->fresh()->statut->value, (bool) $absent->fresh()->remboursement_a_faire]);
        Mail::assertNothingSent();

        \App\Models\Setting::set('suivi_automatique', '0');
        Livewire::actingAs($this->admin)->test(\App\Filament\Pages\Settings::class)->assertSet('data.suivi_automatique', false)->assertSet('data.avis_fenetre', true);
    }

    public function test_client_qui_a_continue_avec_nous_sort_des_remboursements(): void
    {
        [$passe, $note, $avenir, $annule] = [$this->payee('Awa Passe'), $this->payee('Yao Note'), $this->payee('Mariam Avenir'), $this->payee('Koffi Annule')];
        foreach ([$passe, $note, $avenir, $annule] as $r) {
            app(\App\Actions\Reservations\CancelReservation::class)->handle($r, $this->admin);
        }
        $dit = fn (Reservation $r) => $this->post($r->fresh()->lienRemboursement(), ['reponse' => 'reste', 'confirme' => 1])->assertRedirect();
        auth()->logout();

        // Départ à venir : l'équipe valide la place, rien n'est réactivé tout seul.
        $this->get($avenir->fresh()->lienRemboursement())->assertOk()->assertSee('J’ai continué avec CotaTrans');
        $dit($avenir);
        $this->assertSame(['annulee', true, 'reste'], [$avenir->fresh()->statut->value, (bool) $avenir->fresh()->remboursement_a_faire, $avenir->fresh()->rembourse_client]);
        $this->get($avenir->fresh()->lienRemboursement())->assertSee('Notre équipe vérifie votre place');
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('Dit continuer avec CotaTrans');

        $this->travelTo('2027-10-04 10:00');
        app(\App\Actions\Reservations\MarquerRembourse::class)->handle($note->fresh(), $this->admin);
        auth()->logout();
        $dit($passe);
        $this->assertSame(['payee', false, 'voyage'], [$passe->fresh()->statut->value, (bool) $passe->fresh()->remboursement_a_faire, $passe->fresh()->absence_client]);
        $this->assertSame(1, Alerte::where('user_id', $this->admin->id)->where('titre', 'Awa Passe a continué avec CotaTrans')->count());
        $this->get($passe->fresh()->lienRemboursement())->assertSee('Merci d’avoir continué avec nous');
        $dit($passe);
        $this->assertSame(1, Alerte::where('titre', 'Awa Passe a continué avec CotaTrans')->where('user_id', $this->admin->id)->count());

        // Noté remboursé : rien ne change dans les comptes sans l'équipe.
        $dit($note);
        $this->assertNotNull($note->fresh()->rembourse_at);
        $page = Livewire::actingAs($this->admin)->test(Remboursements::class, ['surPage' => true])->assertSee('Yao Note')->assertDontSee('Awa Passe');
        $page->callAction('corriger', arguments: ['r' => $note->id])->assertDontSee('Yao Note');
        $this->assertSame(['payee', null, false], [$note->fresh()->statut->value, $note->fresh()->rembourse_at, (bool) $note->fresh()->remboursement_a_faire]);

        // Départ d'origine annulé : pas de remboursement, réservation toujours annulée.
        $this->depart->forceFill(['statut' => 'annule'])->saveQuietly();
        $this->actingAs($annule->user)->postJson(route('remboursement.repondre', $annule), ['reponse' => 'reste'])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'à jour'));
        $this->assertSame(['annulee', false], [$annule->fresh()->statut->value, (bool) $annule->fresh()->remboursement_a_faire]);
        $this->actingAs($this->agent)->postJson(route('remboursement.repondre', $annule), ['reponse' => 'reste'])->assertNotFound();

        $mail = new \App\Mail\SuiviRemboursement($avenir->fresh());
        $this->assertStringContainsString('continué votre voyage avec CotaTrans', $mail->render());
        $this->assertStringContainsString('continué avec nous', $mail->envelope()->subject);
    }
}
